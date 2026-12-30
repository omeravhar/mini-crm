<?php

namespace App\Http\Controllers;

use App\Exceptions\ProtectedEngineException;
use App\Mail\LeadFollowUpInviteMail;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\LeadStatus;
use App\Models\User;
use App\Notifications\LeadFollowUpScheduledNotification;
use App\Services\ProtectedEngineService;
use App\Support\LeadAssignmentNotifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LeadController extends Controller
{
    private const SOURCES = [
        'website',
        'inbound_call',
        'outbound',
        'referral',
        'event',
        'social',
        'partner',
    ];

    private const PRIORITIES = [
        'low',
        'medium',
        'high',
    ];

    private const LEAD_TYPES = [
        'new',
        'returning',
    ];

    private const PIPELINES = [
        'default',
        'enterprise',
        'smb',
    ];

    private const STAGES = [
        'lead',
        'mql',
        'sql',
        'negotiation',
        'won',
    ];

    private const VISIBILITY = [
        'team',
        'private',
    ];

    private const ARCHIVE_REASON_REQUIRED_STATUSES = [
        'lost',
    ];

    private const OPEN_STATUS_FILTER = '__open__';

    private const SUMMARY_SCOPES = [
        'unassigned',
        'converted',
    ];

    private const ENTRY_TIMEZONE = 'Asia/Jerusalem';

    public function create()
    {
        $this->requireAdmin();

        return view('leads.form', [
            'lead' => new Lead([
                'status' => 'new',
                'priority' => 'medium',
                'lead_type' => 'new',
                'pipeline' => 'default',
                'stage' => 'lead',
                'visibility' => 'team',
            ]),
            'users' => User::orderBy('name')->get(),
            'options' => $this->options(),
            'statusLabels' => $this->statusLabels(),
            'isEditing' => false,
        ]);
    }

    public function store(Request $request)
    {
        $admin = $this->requireAdmin();
        $data = $this->validatedLeadData($request, null, $admin);
        $data['created_by'] = $admin->id;

        $lead = Lead::create($data);
        $lead->load('owner');

        $this->syncFollowUpArtifacts($lead);
        $this->notifyLeadAssignment($lead);

        $route = $request->boolean('save_new')
            ? route('admin.leads.create')
            : route('admin.leads.index');

        return redirect($route)->with('success', __('הליד נשמר בהצלחה.'));
    }

    public function index(Request $request)
    {
        $this->requireAdmin();
        $data = $this->adminIndexData($request);

        if ($request->boolean('fragment')) {
            return response()->json([
                'html' => view('leads.partials.admin-content', $data)->render(),
            ]);
        }

        return view('leads.index', $data);
    }

    public function kanban()
    {
        $user = $this->user();
        $query = Lead::query()->with('owner')->activeRecords()->latest();

        if (! $user?->isAdmin()) {
            $query->where(function ($scope) use ($user) {
                $scope->where('owner_id', $user?->id)->orWhere('created_by', $user?->id);
            });
        }

        $leads = $query->take(500)->get();

        return view('leads.kanban', [
            'leadsByStatus' => $leads->groupBy('status'),
            'statuses' => LeadStatus::statusRowsForDisplay(),
            'statusLabels' => $this->statusLabels(),
        ]);
    }

    public function myLeads(Request $request)
    {
        $user = $this->user();
        $data = $this->myLeadsData($user?->id, $request);

        if ($request->boolean('fragment')) {
            return response()->json([
                'html' => view('leads.partials.my-content', $data)->render(),
            ]);
        }

        return view('leads.my', $data);
    }

    public function archive(Request $request)
    {
        return view('leads.archive', $this->archivedLeadsData($request, $this->user()));
    }

    public function show(Lead $lead)
    {
        $this->authorizeLead($lead);

        return view('leads.show', [
            'lead' => $lead->load(['owner', 'creator', 'customer']),
            'statusLabels' => $this->statusLabels(),
        ]);
    }

    public function edit(Lead $lead)
    {
        $this->authorizeLead($lead);

        return view('leads.form', [
            'lead' => $lead,
            'users' => User::orderBy('name')->get(),
            'options' => $this->options(),
            'statusLabels' => $this->statusLabels(),
            'isEditing' => true,
        ]);
    }

    public function update(Request $request, Lead $lead)
    {
        $user = $this->authorizeLead($lead);
        $data = $this->validatedLeadData($request, $lead, $user);
        $previousOwnerId = $lead->owner_id;
        $previousScheduleSignature = $this->followUpSignature($lead);

        if (! $user->isAdmin()) {
            unset($data['owner_id']);
        }

        $lead->update($data);
        $lead->load('owner');

        $this->syncFollowUpArtifacts($lead, $previousOwnerId, $previousScheduleSignature);
        $this->notifyLeadAssignment($lead, $previousOwnerId);

        return redirect()
            ->route($user->isAdmin() ? 'admin.leads.index' : 'leads.my')
            ->with('success', __('הליד עודכן בהצלחה.'));
    }

    public function destroy(Lead $lead)
    {
        $user = $this->authorizeLead($lead);

        if ($lead->attachment_path) {
            Storage::disk('public')->delete($lead->attachment_path);
        }

        $lead->delete();

        return redirect()
            ->route($user->isAdmin() ? 'admin.leads.index' : 'leads.my')
            ->with('success', __('הליד נמחק בהצלחה.'));
    }

    public function assign(Request $request, Lead $lead)
    {
        $this->requireAdmin();
        $previousOwnerId = $lead->owner_id;
        $previousScheduleSignature = $this->followUpSignature($lead);

        $data = $request->validate([
            'owner_id' => ['nullable', 'exists:users,id'],
        ]);

        $lead->update($data);
        $lead->load('owner');

        $this->syncFollowUpArtifacts($lead, $previousOwnerId, $previousScheduleSignature);
        $this->notifyLeadAssignment($lead, $previousOwnerId);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('שיוך הליד עודכן בהצלחה.'),
                'lead_id' => $lead->id,
                'owner_id' => $lead->owner_id,
                'owner_name' => $lead->owner?->name,
            ]);
        }

        return back()->with('success', __('שיוך הליד עודכן בהצלחה.'));
    }

    public function bulkAssign(Request $request)
    {
        $this->requireAdmin();

        $userIds = User::query()
            ->pluck('id')
            ->map(fn (int $id) => (string) $id)
            ->all();

        $data = $request->validate([
            'lead_ids' => ['required', 'array', 'min:1'],
            'lead_ids.*' => ['required', 'integer', 'distinct', 'exists:leads,id'],
            'owner_id' => ['required', Rule::in(array_merge(['unassigned'], $userIds))],
        ]);

        $leadIds = collect($data['lead_ids'])
            ->map(fn (int|string $id) => (int) $id)
            ->unique()
            ->values();

        $ownerId = $data['owner_id'] === 'unassigned'
            ? null
            : (int) $data['owner_id'];

        $ownerName = $ownerId
            ? User::query()->whereKey($ownerId)->value('name')
            : __('ללא שיוך');

        DB::transaction(function () use ($leadIds, $ownerId) {
            Lead::query()
                ->whereKey($leadIds->all())
                ->get()
                ->each(function (Lead $lead) use ($ownerId) {
                    $previousOwnerId = $lead->owner_id;
                    $previousScheduleSignature = $this->followUpSignature($lead);

                    $lead->update([
                        'owner_id' => $ownerId,
                    ]);
                    $lead->load('owner');

                    $this->syncFollowUpArtifacts($lead, $previousOwnerId, $previousScheduleSignature);
                    $this->notifyLeadAssignment($lead, $previousOwnerId);
                });
        });

        $message = __('שיוך של :count לידים עודכן בהצלחה ל:owner.', [
            'count' => $leadIds->count(),
            'owner' => $ownerName,
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'lead_ids' => $leadIds->all(),
                'owner_id' => $ownerId,
                'owner_name' => $ownerName,
                'count' => $leadIds->count(),
            ]);
        }

        return back()->with('success', $message);
    }

    public function exportCsv(Request $request)
    {
        $this->requireAdmin();

        $filters = $this->leadFilters($request, true);
        $query = Lead::with(['owner'])->activeRecords();
        $this->applyLeadFilters($query, $filters, true);
        $leads = $query->latest()->get();

        $statusLabels = $this->statusLabels();
        $filename = 'leads-' . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($leads, $statusLabels) {
            $handle = fopen('php://output', 'w');
            fputs($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                __('מזהה'), __('שם פרטי'), __('שם משפחה'), __('דוא"ל'), __('טלפון'), __('חברה'), __('תפקיד'),
                __('מקור'), __('קמפיין'), __('סוג ליד'), __('במה התעניין'), __('אחראי'), __('סטטוס'),
                __('מעקב'), __('תאריך כניסה'),
            ]);

            foreach ($leads as $lead) {
                fputcsv($handle, [
                    $lead->id,
                    $lead->first_name,
                    $lead->last_name,
                    $lead->email,
                    $lead->phone,
                    $lead->company,
                    $lead->job_title,
                    $lead->source,
                    $lead->campaign_display,
                    $lead->lead_type_label,
                    $lead->interested_in,
                    $lead->owner?->name,
                    $statusLabels[$lead->status] ?? $lead->status,
                    $lead->formatted_follow_up,
                    $lead->formatted_entry_at,
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function quickUpdate(Request $request, Lead $lead)
    {
        $this->authorizeLead($lead);
        $previousOwnerId = $lead->owner_id;
        $previousScheduleSignature = $this->followUpSignature($lead);

        $data = $request->validate([
            'status' => ['sometimes', 'required', Rule::in($this->statusValues())],
            'priority' => ['sometimes', 'required', Rule::in(self::PRIORITIES)],
            'archive_reason' => ['nullable', 'string', 'max:1000'],
        ]);

        if (! array_key_exists('status', $data)) {
            unset($data['archive_reason']);
        }

        abort_if(empty($data), 422, 'No lead fields were provided for update.');

        if (array_key_exists('status', $data)) {
            $this->applyLeadMutationRules($data, $lead, $this->user(), false);
        }

        $lead->update($data);
        $lead->load('owner');

        if (array_key_exists('status', $data)) {
            $this->syncFollowUpArtifacts($lead, $previousOwnerId, $previousScheduleSignature);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('פרטי הליד עודכנו בהצלחה.'),
                'lead_id' => $lead->id,
                'status' => $lead->status,
                'priority' => $lead->priority,
                'closed_at' => optional($lead->closed_at)->format('Y-m-d H:i'),
                'archived_at' => optional($lead->archived_at)->format('Y-m-d H:i'),
            ]);
        }

        return back()->with('success', __('פרטי הליד עודכנו בהצלחה.'));
    }

    public function convertToCustomer(Lead $lead)
    {
        $this->authorizeLead($lead);

        if (blank($lead->email)) {
            return back()->withErrors([
                'email' => __('לא ניתן להמיר ליד ללקוח בלי כתובת דוא"ל.'),
            ]);
        }

        Customer::updateOrCreate(
            ['lead_id' => $lead->id],
            [
                'owner_id' => $lead->owner_id,
                'first_name' => $lead->first_name,
                'last_name' => $lead->last_name,
                'email' => $lead->email,
                'phone' => $lead->phone,
                'company' => $lead->company,
                'job_title' => $lead->job_title,
                'website' => $lead->website,
                'street' => $lead->street,
                'zip' => $lead->zip,
                'city' => $lead->city,
                'country' => $lead->country,
                'notes' => $lead->notes,
            ],
        );

        $lead->update([
            'converted_to_customer_at' => now(),
            'status' => $lead->status === 'new' ? 'qualified' : $lead->status,
        ]);

        return back()->with('success', __('הליד הומר ללקוח בהצלחה.'));
    }

    private function authorizeLead(Lead $lead): User
    {
        $user = $this->user();

        $isAuthorized = $user?->isAdmin()
            || $lead->owner_id === $user?->id
            || $lead->created_by === $user?->id;

        if (! $isAuthorized) {
            Log::warning('Blocked unauthorized lead access', [
                'lead_id' => $lead->id,
                'lead_owner_id' => $lead->owner_id,
                'lead_created_by' => $lead->created_by,
                'actor_id' => $user?->id,
                'actor_role' => $user?->role,
            ]);
        }

        abort_unless($isAuthorized, 403);

        return $user;
    }

    private function validatedLeadData(Request $request, ?Lead $lead = null, ?User $actor = null): array
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:50'],
            'company' => ['nullable', 'string', 'max:150'],
            'job_title' => ['nullable', 'string', 'max:150'],
            'website' => ['nullable', 'url', 'max:255'],
            'source' => ['nullable', Rule::in(self::SOURCES)],
            'status' => ['required', Rule::in($this->statusValues())],
            'priority' => ['required', Rule::in(self::PRIORITIES)],
            'expected_value' => ['nullable', 'numeric', 'min:0'],
            'interested_in' => ['nullable', 'string', 'max:255'],
            'lead_type' => ['nullable', Rule::in(self::LEAD_TYPES)],
            'external_campaign_name' => ['nullable', 'string', 'max:255'],
            'archive_reason' => ['nullable', 'string', 'max:1000'],
            'follow_up' => ['nullable', 'date', 'required_with:follow_up_time'],
            'follow_up_time' => ['nullable', 'date_format:H:i', 'required_with:follow_up'],
            'tags_text' => ['nullable', 'string', 'max:500'],
            'street' => ['nullable', 'string', 'max:255'],
            'zip' => ['nullable', 'string', 'max:30'],
            'city' => ['nullable', 'string', 'max:100'],
            'country' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string'],
            'attachment' => ['nullable', 'file', 'max:5120'],
            'remove_attachment' => ['nullable', 'boolean'],
            'owner_id' => ['nullable', 'exists:users,id'],
            'pipeline' => ['required', Rule::in(self::PIPELINES)],
            'stage' => ['required', Rule::in(self::STAGES)],
            'visibility' => ['required', Rule::in(self::VISIBILITY)],
        ]);

        $this->applyLeadMutationRules($data, $lead, $actor);

        if ($request->boolean('remove_attachment') && $lead?->attachment_path) {
            Storage::disk('public')->delete($lead->attachment_path);
            $data['attachment_path'] = null;
        }

        if ($request->hasFile('attachment')) {
            if ($lead?->attachment_path) {
                Storage::disk('public')->delete($lead->attachment_path);
            }

            $data['attachment_path'] = $request->file('attachment')->store('lead-attachments', 'public');
        }

        return $data;
    }

    private function options(): array
    {
        return [
            'sources' => self::SOURCES,
            'statuses' => $this->statusValues(),
            'priorities' => self::PRIORITIES,
            'lead_types' => self::LEAD_TYPES,
            'pipelines' => self::PIPELINES,
            'stages' => self::STAGES,
            'visibility' => self::VISIBILITY,
        ];
    }

    private const LEADS_PAGE_LIMIT = 300;

    private function adminIndexData(Request $request): array
    {
        $filters = $this->leadFilters($request, true);
        $query = Lead::with(['owner', 'customer'])
            ->activeRecords();
        $summaryFilters = array_merge($filters, ['summary_scope' => '']);
        $summaryQuery = Lead::query()->activeRecords();

        $this->applyLeadFilters($query, $filters, true);
        $this->applyLeadFilters($summaryQuery, $summaryFilters, true);

        $sort = in_array($filters['sort'], ['date', 'name', 'email', 'campaign', 'lead_type', 'status', 'follow_up'], true) ? $filters['sort'] : 'date';
        $direction = $filters['direction'] === 'asc' ? 'asc' : 'desc';
        match ($sort) {
            'name' => $query->orderBy('first_name', $direction)->orderBy('last_name', $direction),
            'email' => $query->orderBy('email', $direction),
            'campaign' => $query->orderBy('external_campaign_name', $direction)->orderBy('external_campaign_id', $direction),
            'lead_type' => $query->orderBy('lead_type', $direction),
            'status' => $query->orderBy('status', $direction),
            'follow_up' => $query->orderBy('follow_up', $direction),
            default => $query->orderByRaw("COALESCE(received_at, created_at) {$direction}"),
        };
        $leads = $query->orderBy('id', $direction)->take(self::LEADS_PAGE_LIMIT)->get();
        $totalFiltered = (clone $summaryQuery)->count();

        return [
            'leads' => $leads,
            'leadsShown' => $leads->count(),
            'leadsTotal' => $totalFiltered,
            'leadsLimitReached' => $leads->count() >= self::LEADS_PAGE_LIMIT && $totalFiltered > self::LEADS_PAGE_LIMIT,
            'leadSummary' => [
                'total' => $totalFiltered,
                'unassigned' => (clone $summaryQuery)->whereNull('owner_id')->count(),
                'converted' => (clone $summaryQuery)->whereHas('customer')->count(),
            ],
            'users' => User::orderBy('name')->get(),
            'options' => $this->options(),
            'statusLabels' => $this->statusLabels(),
            'filters' => $filters,
            'campaignOptions' => $this->campaignOptions(),
        ];
    }

    private function myLeadsData(?int $userId, Request $request): array
    {
        $filters = $this->leadFilters($request, false);
        $query = Lead::with(['owner', 'customer'])
            ->where('owner_id', $userId)
            ->activeRecords();

        $this->applyLeadFilters($query, $filters, false);

        return [
            'leads' => $query->latest()->get(),
            'options' => $this->options(),
            'statusLabels' => $this->statusLabels(),
            'filters' => $filters,
            'campaignOptions' => $this->campaignOptions($userId, true),
        ];
    }

    private function archivedLeadsData(Request $request, ?User $user = null): array
    {
        $isAdmin = $user?->isAdmin() ?? false;
        $filters = $this->leadFilters($request, true);

        if (! Lead::supportsArchivedAtColumn()) {
            return [
                'leads' => collect(),
                'archiveSummary' => [
                    'total' => 0,
                    'won' => 0,
                    'lost' => 0,
                ],
                'users' => User::orderBy('name')->get(),
                'options' => $this->options(),
                'statusLabels' => $this->statusLabels(),
                'filters' => $filters,
                'campaignOptions' => [],
                'archiveRoute' => route('leads.archive'),
                'activeLeadsRoute' => route($isAdmin ? 'admin.leads.index' : 'leads.my'),
                'isAdminArchive' => $isAdmin,
            ];
        }

        $query = Lead::with(['owner', 'customer', 'creator', 'archiver'])
            ->archivedRecords();
        $summaryFilters = array_merge($filters, ['status' => '']);
        $summaryQuery = Lead::query()->archivedRecords();

        $this->applyLeadFilters($query, $filters, true);
        $this->applyLeadFilters($summaryQuery, $summaryFilters, true);

        return [
            'leads' => $query->orderByDesc('archived_at')->orderByDesc('id')->get(),
            'archiveSummary' => [
                'total' => (clone $summaryQuery)->count(),
                'won' => (clone $summaryQuery)->where('status', 'won')->count(),
                'lost' => (clone $summaryQuery)->where('status', 'lost')->count(),
            ],
            'users' => User::orderBy('name')->get(),
            'options' => $this->options(),
            'statusLabels' => $this->statusLabels(),
            'filters' => $filters,
            'campaignOptions' => $this->campaignOptions(null, false, true),
            'archiveRoute' => route('leads.archive'),
            'activeLeadsRoute' => route($isAdmin ? 'admin.leads.index' : 'leads.my'),
            'isAdminArchive' => $isAdmin,
        ];
    }

    private function campaignOptions(?int $ownerId = null, bool $restrictToOwner = false, bool $archivedOnly = false, ?User $accessibleTo = null): array
    {
        if ($restrictToOwner && ! $ownerId) {
            return [];
        }

        $leads = Lead::query()
            ->when($restrictToOwner, fn (Builder $query) => $query->where('owner_id', $ownerId))
            ->when($accessibleTo && ! $accessibleTo->isAdmin(), function (Builder $query) use ($accessibleTo) {
                $query->where(function (Builder $builder) use ($accessibleTo) {
                    $builder
                        ->where('owner_id', $accessibleTo->id)
                        ->orWhere('created_by', $accessibleTo->id);
                });
            })
            ->when($archivedOnly, fn (Builder $query) => $query->archivedRecords())
            ->when(! $archivedOnly, fn (Builder $query) => $query->activeRecords())
            ->where(function (Builder $query) {
                $query
                    ->whereNotNull('external_campaign_name')
                    ->orWhereNotNull('external_campaign_id');
            })
            ->get(['external_campaign_name', 'external_campaign_id']);

        $options = [];

        foreach ($leads as $lead) {
            $value = trim((string) ($lead->external_campaign_name ?: $lead->external_campaign_id));
            $label = $lead->campaign_display;

            if ($value === '' || ! $label || array_key_exists($value, $options)) {
                continue;
            }

            $options[$value] = $label;
        }

        asort($options, SORT_NATURAL | SORT_FLAG_CASE);

        return $options;
    }

    private function followUpSignature(Lead $lead): ?string
    {
        $followUpAt = $lead->follow_up_at;

        if (! $followUpAt) {
            return null;
        }

        return implode('|', [
            $lead->owner_id,
            $followUpAt->format('Y-m-d H:i'),
        ]);
    }

    private function syncFollowUpArtifacts(Lead $lead, ?int $previousOwnerId = null, ?string $previousSignature = null): void
    {
        $lead->loadMissing('owner');

        $plan = $this->followUpPlan($lead, $previousOwnerId, $previousSignature);

        if (($plan['should_skip'] ?? false) === true) {
            return;
        }

        collect((array) ($plan['delete_notification_owner_ids'] ?? []))
            ->filter()
            ->unique()
            ->each(fn (int $ownerId) => $this->deleteLeadFollowUpNotifications($ownerId, $lead->id));

        if (($plan['should_notify_owner'] ?? false) !== true || ! $lead->owner) {
            return;
        }

        $followUpAt = $lead->follow_up_at;
        if (! $followUpAt) {
            return;
        }

        $lead->owner->notify(new LeadFollowUpScheduledNotification($lead, $followUpAt));

        if (($plan['should_queue_mail'] ?? false) === true && $lead->owner->email) {
            Mail::to($lead->owner->email)->queue(
                new LeadFollowUpInviteMail($lead, $lead->owner, $followUpAt)
            );
        }
    }

    private function deleteLeadFollowUpNotifications(int $ownerId, int $leadId): void
    {
        $owner = User::find($ownerId);

        if (! $owner) {
            return;
        }

        $owner->notifications()
            ->where('type', LeadFollowUpScheduledNotification::class)
            ->where('data->lead_id', $leadId)
            ->delete();
    }

    private function notifyLeadAssignment(Lead $lead, ?int $previousOwnerId = null): void
    {
        app(LeadAssignmentNotifier::class)->notifyIfAssigned($lead, $previousOwnerId);
    }

    private function leadFilters(Request $request, bool $allowOwnerFilter): array
    {
        return [
            'q' => trim((string) $request->input('q', '')),
            'status' => (string) $request->input('status', ''),
            'priority' => (string) $request->input('priority', ''),
            'lead_type' => (string) $request->input('lead_type', ''),
            'owner_id' => $allowOwnerFilter ? (string) $request->input('owner_id', '') : '',
            'campaign' => trim((string) $request->input('campaign', '')),
            'entry_from' => trim((string) $request->input('entry_from', '')),
            'entry_to' => trim((string) $request->input('entry_to', '')),
            'follow_up_scope' => (string) $request->input('follow_up_scope', ''),
            'summary_scope' => $allowOwnerFilter ? (string) $request->input('summary_scope', '') : '',
            'sort' => (string) $request->input('sort', 'date'),
            'direction' => (string) $request->input('direction', 'desc'),
        ];
    }

    private function applyLeadFilters(Builder $query, array $filters, bool $allowOwnerFilter): void
    {
        $plan = $this->leadFilterPlan($filters, $allowOwnerFilter);

        $searchTerm = (string) ($plan['search_term'] ?? '');
        if ($searchTerm !== '') {
            $term = '%' . $searchTerm . '%';
            $tokens = collect((array) ($plan['search_tokens'] ?? []))
                ->map(fn (mixed $token) => trim((string) $token))
                ->filter()
                ->values();

            $query->where(function (Builder $builder) use ($term) {
                $builder
                    ->where('first_name', 'like', $term)
                    ->orWhere('last_name', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('phone', 'like', $term)
                    ->orWhere('company', 'like', $term)
                    ->orWhere('interested_in', 'like', $term)
                    ->orWhere('external_campaign_name', 'like', $term)
                    ->orWhere('external_campaign_id', 'like', $term);
            });

            if ($tokens->count() > 1) {
                $query->where(function (Builder $builder) use ($tokens) {
                    foreach ($tokens as $token) {
                        $likeToken = '%' . $token . '%';

                        $builder->where(function (Builder $tokenQuery) use ($likeToken) {
                            $tokenQuery
                                ->where('first_name', 'like', $likeToken)
                                ->orWhere('last_name', 'like', $likeToken);
                        });
                    }
                });
            }
        }

        if (($plan['status_mode'] ?? null) === 'open') {
            $query->whereNotIn('status', (array) ($plan['closed_statuses'] ?? []));
        } elseif (($plan['status_mode'] ?? null) === 'exact') {
            $query->where('status', (string) ($plan['status_value'] ?? ''));
        }

        if (($priority = $plan['priority'] ?? null) !== null) {
            $query->where('priority', (string) $priority);
        }

        if (($leadType = $plan['lead_type'] ?? null) !== null) {
            $query->where('lead_type', (string) $leadType);
        }

        if ($allowOwnerFilter && ($plan['owner_mode'] ?? null) === 'unassigned') {
            $query->whereNull('owner_id');
        } elseif ($allowOwnerFilter && ($plan['owner_mode'] ?? null) === 'exact' && is_numeric($plan['owner_id'] ?? null)) {
            $query->where('owner_id', (int) $plan['owner_id']);
        }

        if (($campaign = $plan['campaign'] ?? null) !== null) {
            $query->where(function (Builder $builder) use ($campaign) {
                $builder
                    ->where('external_campaign_name', $campaign)
                    ->orWhere('external_campaign_id', $campaign);
            });
        }

        if (($entryFrom = $plan['entry_from_datetime'] ?? null) !== null) {
            $query->whereRaw('COALESCE(received_at, created_at) >= ?', [$entryFrom]);
        }

        if (($entryTo = $plan['entry_to_datetime'] ?? null) !== null) {
            $query->whereRaw('COALESCE(received_at, created_at) <= ?', [$entryTo]);
        }

        $today = (string) ($plan['today'] ?? Carbon::now(config('app.timezone'))->toDateString());

        match ($plan['follow_up_scope'] ?? null) {
            'today' => $query->whereDate('follow_up', $today),
            'upcoming' => $query->whereDate('follow_up', '>', $today),
            'overdue' => $query->whereDate('follow_up', '<', $today),
            'none' => $query->whereNull('follow_up'),
            default => null,
        };

        if ($allowOwnerFilter && ($plan['summary_scope'] ?? null) !== null) {
            match ($plan['summary_scope']) {
                'unassigned' => $query->whereNull('owner_id'),
                'converted' => $query->whereHas('customer'),
                default => null,
            };
        }
    }

    private function applyLeadMutationRules(array &$data, ?Lead $lead = null, ?User $actor = null, bool $includeNormalizedFields = true): void
    {
        try {
            $response = $this->protectedEngine()->run('lead_mutation_rules', [
                'status' => (string) ($data['status'] ?? $lead?->status ?? ''),
                'archive_reason' => $data['archive_reason'] ?? null,
                'tags_text' => (string) ($data['tags_text'] ?? ''),
                'follow_up' => $data['follow_up'] ?? null,
                'follow_up_time' => $data['follow_up_time'] ?? null,
                'lead_type' => $data['lead_type'] ?? null,
                'existing_lead' => $this->existingLeadState($lead),
                'actor_id' => $actor?->id,
                'closed_statuses' => $this->closedStatuses(),
                'archive_reason_required_statuses' => self::ARCHIVE_REASON_REQUIRED_STATUSES,
                'now' => now()->toIso8601String(),
            ]);
        } catch (ProtectedEngineException $exception) {
            if ($exception->engineCode() === 'archive_reason_required') {
                throw ValidationException::withMessages([
                    'archive_reason' => (string) data_get(
                        $exception->engineResponse(),
                        'details.message',
                        __('יש למלא סיבה לפני העברת הליד לארכיון.')
                    ),
                ]);
            }

            throw $exception;
        }

        $engineData = $response['data'] ?? [];
        if (! is_array($engineData)) {
            throw new \RuntimeException('Protected engine returned an invalid lead mutation payload.');
        }

        if ($includeNormalizedFields) {
            $data['tags'] = collect((array) ($engineData['tags'] ?? []))
                ->map(fn (mixed $tag) => trim((string) $tag))
                ->filter()
                ->values()
                ->all();
            unset($data['tags_text']);

            $data['lead_type'] = (string) ($engineData['lead_type'] ?? ($data['lead_type'] ?? $lead?->lead_type ?? 'new'));
            $data['follow_up_time'] = $engineData['follow_up_time'] ?? null;
        }

        $data['closed_at'] = $engineData['closed_at'] ?? null;
        $data['archived_at'] = $engineData['archived_at'] ?? null;
        $data['archived_by'] = $engineData['archived_by'] ?? null;
        $data['archive_reason'] = $engineData['archive_reason'] ?? null;
        $data = Lead::filterLifecycleAttributes($data);
    }

    /**
     * @return array<string, mixed>
     */
    private function followUpPlan(Lead $lead, ?int $previousOwnerId = null, ?string $previousSignature = null): array
    {
        $response = $this->protectedEngine()->run('lead_follow_up_plan', [
            'lead' => [
                'id' => $lead->id,
                'owner_id' => $lead->owner_id,
                'owner_email' => $lead->owner?->email,
                'status' => $lead->status,
                'follow_up_at' => $lead->follow_up_at?->toIso8601String(),
            ],
            'previous_owner_id' => $previousOwnerId,
            'previous_signature' => $previousSignature,
            'closed_statuses' => $this->closedStatuses(),
            'now' => Carbon::now(config('app.timezone'))->toIso8601String(),
            'today_start' => Carbon::now(config('app.timezone'))->startOfDay()->toIso8601String(),
        ]);

        $plan = $response['data'] ?? [];
        if (! is_array($plan)) {
            throw new \RuntimeException('Protected engine returned an invalid follow-up plan.');
        }

        return $plan;
    }

    /**
     * @param  array<string, string>  $filters
     * @return array<string, mixed>
     */
    private function leadFilterPlan(array $filters, bool $allowOwnerFilter): array
    {
        $response = $this->protectedEngine()->run('lead_filter_plan', [
            'filters' => $filters,
            'allow_owner_filter' => $allowOwnerFilter,
            'status_values' => $this->statusValues(),
            'closed_statuses' => $this->closedStatuses(),
            'priorities' => self::PRIORITIES,
            'lead_types' => self::LEAD_TYPES,
            'summary_scopes' => self::SUMMARY_SCOPES,
            'open_status_filter' => self::OPEN_STATUS_FILTER,
            'timezone' => (string) config('app.timezone'),
            'entry_timezone' => self::ENTRY_TIMEZONE,
            'now' => Carbon::now(config('app.timezone'))->toIso8601String(),
        ]);

        $plan = $response['data'] ?? [];
        if (! is_array($plan)) {
            throw new \RuntimeException('Protected engine returned an invalid lead filter plan.');
        }

        return $plan;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function existingLeadState(?Lead $lead): ?array
    {
        if (! $lead) {
            return null;
        }

        return [
            'status' => $lead->status,
            'lead_type' => $lead->lead_type,
            'closed_at' => Lead::supportsClosedAtColumn() ? $lead->closed_at?->toIso8601String() : null,
            'archived_at' => Lead::supportsArchivedAtColumn() ? $lead->archived_at?->toIso8601String() : null,
            'archived_by' => Lead::supportsArchivedByColumn() ? $lead->archived_by : null,
            'archive_reason' => Lead::supportsArchiveReasonColumn() ? $lead->archive_reason : null,
        ];
    }
    private function statusValues(): array
    {
        return LeadStatus::values();
    }

    private function statusLabels(): array
    {
        return LeadStatus::labels();
    }

    private function closedStatuses(): array
    {
        return LeadStatus::closedValues();
    }

    private function protectedEngine(): ProtectedEngineService
    {
        return app(ProtectedEngineService::class);
    }
}
