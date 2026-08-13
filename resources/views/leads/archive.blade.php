@extends('layouts.crm')

@php
    $statusLabels = $statusLabels ?? [];
    $priorityLabels = [
        'low' => __('נמוכה'),
        'medium' => __('בינונית'),
        'high' => __('גבוהה'),
    ];
    $leadTypeLabels = [
        'new' => __('חדש'),
        'returning' => __('חוזר'),
    ];
    $visibilityLabels = [
        'team' => __('צוות'),
        'private' => __('פרטי'),
    ];
    $sourceLabels = [
        'website' => __('אתר אינטרנט'),
        'inbound_call' => __('שיחה נכנסת'),
        'outbound' => __('פנייה יזומה'),
        'referral' => __('הפניה'),
        'event' => __('אירוע'),
        'social' => __('רשתות חברתיות'),
        'partner' => __('שותף'),
    ];
    $summaryBaseFilters = collect($filters ?? [])
        ->except('status')
        ->filter(fn ($value) => filled($value))
        ->all();
    $summaryCardUrl = function (?string $status = null) use ($archiveRoute, $summaryBaseFilters): string {
        $query = $summaryBaseFilters;

        if (filled($status)) {
            $query['status'] = $status;
        }

        $queryString = http_build_query($query);

        return $queryString !== '' ? $archiveRoute . '?' . $queryString : $archiveRoute;
    };
    $summaryCards = [
        [
            'label' => __('סה"כ בארכיון'),
            'count' => $archiveSummary['total'] ?? 0,
            'href' => $summaryCardUrl(),
            'active' => ($filters['status'] ?? '') === '',
        ],
        [
            'label' => $statusLabels['won'] ?? __('נסגר בהצלחה'),
            'count' => $archiveSummary['won'] ?? 0,
            'href' => $summaryCardUrl('won'),
            'active' => ($filters['status'] ?? '') === 'won',
        ],
        [
            'label' => __('אבודים / לא רלוונטיים'),
            'count' => $archiveSummary['lost'] ?? 0,
            'href' => $summaryCardUrl('lost'),
            'active' => ($filters['status'] ?? '') === 'lost',
        ],
    ];
@endphp

@section('pageTitle', __('ארכיון לידים'))
@section('pageSubtitle', __('כל הלידים שהועברו לארכיון, כולל היסטוריית המידע, זמן הארכוב ומי שביצע אותו'))

@section('pageActions')
    <div class="d-flex flex-wrap gap-2 justify-content-end">
        <a class="btn btn-outline-secondary" href="{{ $activeLeadsRoute }}">{{ __('לידים פעילים') }}</a>
        @if ($isAdminArchive)
            <a class="btn btn-primary" href="{{ route('admin.leads.create') }}">{{ __('יצירת ליד') }}</a>
        @endif
    </div>
@endsection

@section('pageHeaderExtras')
    <form method="GET" action="{{ $archiveRoute }}" class="card shadow-sm border-0 mb-4">
        <div class="card-body">
            <div class="row g-3 align-items-end">
                <div class="col-lg-4">
                    <label class="form-label" for="q">{{ __('חיפוש') }}</label>
                    <input class="form-control" id="q" name="q" value="{{ $filters['q'] }}" placeholder="{{ __('שם, טלפון, מייל, חברה או קמפיין') }}">
                </div>
                <div class="col-sm-6 col-lg-2">
                    <label class="form-label" for="status">{{ __('סטטוס') }}</label>
                    <select class="form-select" id="status" name="status">
                        <option value="">{{ __('כל הסטטוסים') }}</option>
                        @foreach ($options['statuses'] as $status)
                            <option value="{{ $status }}" @selected($filters['status'] === $status)>{{ $statusLabels[$status] ?? $status }}</option>
                        @endforeach
                    </select>
                </div>
                    <div class="col-sm-6 col-lg-2">
                        <label class="form-label" for="owner_id">{{ __('אחראי') }}</label>
                        <select class="form-select" id="owner_id" name="owner_id">
                            <option value="">{{ __('כל האחראים') }}</option>
                            <option value="unassigned" @selected($filters['owner_id'] === 'unassigned')>{{ __('ללא שיוך') }}</option>
                            @foreach ($users as $user)
                                <option value="{{ $user->id }}" @selected($filters['owner_id'] === (string) $user->id)>{{ $user->name }}</option>
                            @endforeach
                        </select>
                    </div>
                <div class="col-sm-6 col-lg-2">
                    <label class="form-label" for="campaign">{{ __('קמפיין') }}</label>
                    <select class="form-select" id="campaign" name="campaign">
                        <option value="">{{ __('כל הקמפיינים') }}</option>
                        @foreach ($campaignOptions as $campaignValue => $campaignLabel)
                            <option value="{{ $campaignValue }}" @selected($filters['campaign'] === $campaignValue)>{{ $campaignLabel }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-sm-6 col-lg-2 d-grid gap-2">
                    <button class="btn btn-dark" type="submit">{{ __('סינון') }}</button>
                    <a class="btn btn-outline-secondary" href="{{ $archiveRoute }}">{{ __('ניקוי') }}</a>
                </div>
            </div>
        </div>
    </form>
@endsection

@section('content')
    <style>
        .archive-leads-grid {
            display: grid;
            gap: 1rem;
        }

        .archive-lead-card {
            border: 0;
            border-radius: 18px;
            overflow: hidden;
        }

        .archive-lead-card summary {
            list-style: none;
            cursor: pointer;
            padding: 1rem 1.25rem;
            background: linear-gradient(135deg, #f8fafc 0%, #eef2ff 100%);
        }

        .archive-lead-card summary::-webkit-details-marker {
            display: none;
        }

        .archive-lead-summary {
            display: grid;
            gap: 0.85rem;
        }

        .archive-lead-summary__title {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.6rem;
        }

        .archive-lead-summary__meta {
            display: grid;
            gap: 0.35rem;
            color: #475569;
            font-size: 0.92rem;
        }

        .archive-lead-body {
            padding: 1.25rem;
        }

        .archive-lead-body__grid {
            display: grid;
            gap: 1rem;
        }

        .archive-info-grid {
            display: grid;
            gap: 0.85rem;
        }

        .archive-info-card {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 1rem;
        }

        .archive-info-card dt {
            color: #64748b;
            font-size: 0.82rem;
            margin-bottom: 0.2rem;
        }

        .archive-info-card dd {
            margin-bottom: 0.75rem;
        }

        .archive-info-card dd:last-child {
            margin-bottom: 0;
        }

        .archive-summary-card {
            display: block;
            height: 100%;
            color: inherit;
            text-decoration: none;
            border-radius: 18px;
            transition: transform 0.18s ease, box-shadow 0.18s ease;
        }

        .archive-summary-card:hover {
            transform: translateY(-2px);
        }

        .archive-summary-card:focus-visible {
            outline: 3px solid rgba(37, 99, 235, 0.18);
            outline-offset: 3px;
        }

        .archive-summary-card .card-body {
            display: grid;
            gap: 0.45rem;
            min-height: 100%;
        }

        .archive-summary-card__label {
            color: #64748b;
            font-size: 0.92rem;
        }

        .archive-summary-card__value {
            font-size: 2.35rem;
            font-weight: 700;
            line-height: 1;
        }

        .archive-summary-card__hint {
            color: #94a3b8;
            font-size: 0.82rem;
        }

        .archive-summary-card .card {
            height: 100%;
        }

        .archive-summary-card.is-active .card {
            box-shadow: 0 0 0 2px #2563eb, 0 20px 40px -28px rgba(37, 99, 235, 0.75) !important;
        }

        .archive-summary-card.is-active .archive-summary-card__label,
        .archive-summary-card.is-active .archive-summary-card__hint,
        .archive-summary-card.is-active .text-muted.small {
            color: #1d4ed8;
        }

        @media (min-width: 992px) {
            .archive-lead-summary {
                grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr);
                align-items: center;
            }

            .archive-lead-body__grid {
                grid-template-columns: minmax(0, 1.1fr) minmax(320px, 0.9fr);
            }

            .archive-info-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
    </style>

    <div class="row g-4 mb-4">
        <div class="col-md-4">
            <a
                class="archive-summary-card @if($summaryCards[0]['active']) is-active @endif"
                href="{{ $summaryCards[0]['href'] }}"
                @if($summaryCards[0]['active']) aria-current="page" @endif
            >
            <div class="card shadow-sm border-0">
                <div class="card-body">
                    <div class="text-muted small">{{ __('סה"כ בארכיון') }}</div>
                    <div class="archive-summary-card__value">{{ number_format((int) $summaryCards[0]['count']) }}</div>
                    <div class="archive-summary-card__hint">{{ $summaryCards[0]['active'] ? __('הסינון פעיל') : __('לחיצה לסינון לפי הסטטוס') }}</div>
                </div>
            </div>
            </a>
        </div>
        <div class="col-md-4">
            <a
                class="archive-summary-card @if($summaryCards[1]['active']) is-active @endif"
                href="{{ $summaryCards[1]['href'] }}"
                @if($summaryCards[1]['active']) aria-current="page" @endif
            >
            <div class="card shadow-sm border-0">
                <div class="card-body">
                    <div class="text-muted small">{{ __('נסגרו בהצלחה') }}</div>
                    <div class="archive-summary-card__value">{{ number_format((int) $summaryCards[1]['count']) }}</div>
                    <div class="archive-summary-card__hint">{{ $summaryCards[1]['active'] ? __('הסינון פעיל') : __('לחיצה לסינון לפי הסטטוס') }}</div>
                </div>
            </div>
            </a>
        </div>
        <div class="col-md-4">
            <a
                class="archive-summary-card @if($summaryCards[2]['active']) is-active @endif"
                href="{{ $summaryCards[2]['href'] }}"
                @if($summaryCards[2]['active']) aria-current="page" @endif
            >
            <div class="card shadow-sm border-0">
                <div class="card-body">
                    <div class="text-muted small">{{ __('אבודים / לא רלוונטיים') }}</div>
                    <div class="archive-summary-card__value">{{ number_format((int) $summaryCards[2]['count']) }}</div>
                    <div class="archive-summary-card__hint">{{ $summaryCards[2]['active'] ? __('הסינון פעיל') : __('לחיצה לסינון לפי הסטטוס') }}</div>
                </div>
            </div>
            </a>
        </div>
    </div>

    <div class="archive-leads-grid">
        @forelse ($leads as $lead)
            <details class="card shadow-sm archive-lead-card" @if ($loop->first) open @endif>
                <summary>
                    <div class="archive-lead-summary">
                        <div>
                            <div class="archive-lead-summary__title">
                                <span class="h5 mb-0">{{ $lead->full_name }}</span>
                                @include('partials.lead-status-badge', ['status' => $lead->status, 'statusLabels' => $statusLabels])
                            </div>
                            <div class="text-muted small mt-2">
                                {{ $lead->campaign_display ?: __('ללא קמפיין') }}
                                @if ($lead->company)
                                    <span class="mx-1">•</span>{{ $lead->company }}
                                @endif
                                @if ($lead->phone)
                                    <span class="mx-1">•</span>{{ $lead->phone }}
                                @endif
                            </div>
                        </div>
                        <div class="archive-lead-summary__meta">
                            <div><strong>{{ __('בארכיון מ:') }}</strong> {{ $lead->formatted_archived_at ?: __('לא זמין') }}</div>
                            <div><strong>{{ __('הועבר על ידי:') }}</strong> {{ $lead->archiver?->name ?: __('לא ידוע') }}</div>
                            <div><strong>{{ __('אחראי:') }}</strong> {{ $lead->owner?->name ?: __('ללא שיוך') }}</div>
                            @if ($lead->archive_reason)
                                <div><strong>{{ __('סיבה:') }}</strong> {{ $lead->archive_reason }}</div>
                            @endif
                        </div>
                    </div>
                </summary>
                <div class="archive-lead-body">
                    <div class="archive-lead-body__grid">
                        <div class="archive-info-grid">
                            <dl class="archive-info-card mb-0">
                                <dt>{{ __('פרטי קשר') }}</dt>
                                <dd>
                                    {{ $lead->full_name }}<br>
                                    {{ $lead->email ?: __('ללא מייל') }}<br>
                                    {{ $lead->phone ?: __('ללא טלפון') }}
                                </dd>
                                <dt>{{ __('חברה ותפקיד') }}</dt>
                                <dd>{{ $lead->company ?: __('ללא חברה') }} / {{ $lead->job_title ?: __('ללא תפקיד') }}</dd>
                                <dt>{{ __('מקור') }}</dt>
                                <dd>{{ $sourceLabels[$lead->source] ?? ($lead->source ?: __('לא צוין')) }}</dd>
                                <dt>{{ __('אתר') }}</dt>
                                <dd>{{ $lead->website ?: __('ללא אתר') }}</dd>
                            </dl>

                            <dl class="archive-info-card mb-0">
                                <dt>{{ __('פרטי ליד') }}</dt>
                                <dd>
                                    {{ __('קמפיין:') }} {{ $lead->campaign_display ?: __('ללא קמפיין') }}<br>
                                    {{ __('התעניין ב:') }} {{ $lead->interested_in ?: __('לא צוין') }}<br>
                                    {{ __('סוג ליד:') }} {{ $leadTypeLabels[$lead->lead_type] ?? $lead->lead_type_label }}<br>
                                    {{ __('עדיפות:') }} {{ $priorityLabels[$lead->priority] ?? $lead->priority }}
                                </dd>
                                <dt>{{ __('שיוך') }}</dt>
                                <dd>
                                    {{ __('אחראי:') }} {{ $lead->owner?->name ?: __('ללא שיוך') }}<br>
                                    {{ __('יוצר:') }} {{ $lead->creator?->name ?: __('לא ידוע') }}
                                </dd>
                                <dt>{{ __('צינור') }}</dt>
                                <dd>
                                    Pipeline: {{ $lead->pipeline ?: __('לא צוין') }}<br>
                                    Stage: {{ $lead->stage ?: __('לא צוין') }}<br>
                                    {{ __('נראות:') }} {{ $visibilityLabels[$lead->visibility] ?? $lead->visibility }}
                                </dd>
                            </dl>

                            <dl class="archive-info-card mb-0">
                                <dt>{{ __('תאריכים') }}</dt>
                                <dd>
                                    {{ __('כניסה:') }} {{ $lead->formatted_entry_at ?: __('לא זמין') }}<br>
                                    {{ __('מעקב:') }} {{ $lead->formatted_follow_up ?: __('לא נקבע') }}<br>
                                    {{ __('סגירה:') }} {{ optional($lead->closed_at)->format('Y-m-d H:i') ?: __('לא זמין') }}<br>
                                    {{ __('ארכוב:') }} {{ $lead->formatted_archived_at ?: __('לא זמין') }}
                                </dd>
                                <dt>{{ __('ערך צפוי') }}</dt>
                                <dd>{{ $lead->expected_value !== null ? number_format((float) $lead->expected_value, 2) : __('לא הוגדר') }}</dd>
                                <dt>{{ __('הוסב ללקוח') }}</dt>
                                <dd>{{ $lead->customer ? __('כן') : __('לא') }}</dd>
                            </dl>

                            <dl class="archive-info-card mb-0">
                                <dt>{{ __('כתובת') }}</dt>
                                <dd>
                                    {{ $lead->street ?: __('ללא רחוב') }}<br>
                                    {{ $lead->city ?: __('ללא עיר') }}<br>
                                    {{ $lead->zip ?: __('ללא מיקוד') }}<br>
                                    {{ $lead->country ?: __('ללא מדינה') }}
                                </dd>
                                <dt>{{ __('תגיות') }}</dt>
                                <dd>{{ implode(', ', $lead->tags ?? []) !== '' ? implode(', ', $lead->tags ?? []) : __('ללא תגיות') }}</dd>
                                <dt>{{ __('קובץ מצורף') }}</dt>
                                <dd>
                                    @if ($lead->attachment_path)
                                        <a href="{{ asset('storage/' . $lead->attachment_path) }}" target="_blank" rel="noopener">{{ __('פתיחת הקובץ') }}</a>
                                    @else
                                        {{ __('ללא קובץ') }}
                                    @endif
                                </dd>
                            </dl>
                        </div>

                        <div class="d-grid gap-3">
                            <div class="archive-info-card">
                                <div class="small text-muted mb-2">{{ __('סיבת ארכוב') }}</div>
                                <div>{{ $lead->archive_reason ?: __('לא נשמרה סיבה') }}</div>
                            </div>
                            <div class="archive-info-card">
                                <div class="small text-muted mb-2">{{ __('הערות') }}</div>
                                <div>{{ $lead->notes ?: __('אין הערות שמורות') }}</div>
                            </div>
                            <div class="icon-action-group">
                                <a class="btn btn-outline-primary" href="{{ route('leads.edit', $lead) }}" title="{{ __('עריכה') }}" aria-label="{{ __('עריכה') }}"><i class="bi bi-pencil-square icon-action-icon" aria-hidden="true"></i><span class="visually-hidden">{{ __('עריכה') }}</span></a>
                                @if (! $lead->customer)
                                    <form method="POST" action="{{ route('leads.convert', $lead) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-outline-success" title="{{ __('המרה ללקוח') }}" aria-label="{{ __('המרה ללקוח') }}"><i class="bi bi-person-check icon-action-icon icon-action-icon--success" aria-hidden="true"></i><span class="visually-hidden">{{ __('המרה ללקוח') }}</span></button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </details>
        @empty
            <div class="card shadow-sm border-0">
                <div class="card-body text-center py-5 text-muted">
                    {{ __('אין לידים בארכיון לפי הסינון שבחרת.') }}
                </div>
            </div>
        @endforelse
    </div>
@endsection
