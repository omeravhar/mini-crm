<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ProtectedEngineException;
use DateTimeImmutable;
use DateTimeZone;

class DevEngineService
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function run(string $action, array $payload): array
    {
        try {
            $data = match ($action) {
                'calculate_order_price' => $this->calculateOrderPrice($payload),
                'lead_mutation_rules'   => $this->leadMutationRules($payload),
                'lead_follow_up_plan'   => $this->leadFollowUpPlan($payload),
                'lead_filter_plan'      => $this->leadFilterPlan($payload),
                default => throw $this->engineError('unsupported_action', "Unsupported action: {$action}"),
            };

            return [
                'success' => true,
                'action'  => $action,
                'data'    => $data,
            ];
        } catch (EngineFailure $e) {
            throw new ProtectedEngineException($e->getMessage(), [
                'success' => false,
                'error'   => $e->getMessage(),
                'code'    => $e->engineCode,
                'details' => $e->details,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function calculateOrderPrice(array $payload): array
    {
        $subtotal = 0.0;
        foreach ((array) ($payload['items'] ?? []) as $item) {
            $subtotal += ((float) ($item['qty'] ?? 0)) * ((float) ($item['unit_price'] ?? 0));
        }

        $discountPercent = match (strtolower(trim((string) ($payload['customer_type'] ?? '')))) {
            'gold'   => 10.0,
            'silver' => 5.0,
            default  => 0.0,
        };

        $discountAmount = $subtotal * ($discountPercent / 100);

        return [
            'subtotal'         => $subtotal,
            'discount_percent' => $discountPercent,
            'discount_amount'  => $discountAmount,
            'total'            => $subtotal - $discountAmount,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function leadMutationRules(array $payload): array
    {
        $status                 = trim((string) ($payload['status'] ?? ''));
        $closedStatuses         = $this->normalizeStringArray($payload['closed_statuses'] ?? []);
        $requiredReasonStatuses = $this->normalizeStringArray($payload['archive_reason_required_statuses'] ?? []);
        $existingLead           = is_array($payload['existing_lead'] ?? null) ? $payload['existing_lead'] : null;
        $reason                 = trim((string) ($payload['archive_reason'] ?? ''));

        if (in_array($status, $requiredReasonStatuses, true) && $reason === '') {
            throw $this->engineError('archive_reason_required', 'Archive reason is required for the selected status.', [
                'field'   => 'archive_reason',
                'message' => __('יש למלא סיבה לפני העברת הליד לארכיון.'),
            ]);
        }

        $now            = $this->parseTimestamp((string) ($payload['now'] ?? ''));
        $isClosedStatus = in_array($status, $closedStatuses, true);
        $wasClosedStatus = $existingLead && in_array(trim((string) ($existingLead['status'] ?? '')), $closedStatuses, true);

        $closedAt = null;
        if ($isClosedStatus) {
            if (! $existingLead || ! $wasClosedStatus) {
                $closedAt = $this->formatTimestamp($now);
            } elseif (! empty($existingLead['closed_at'])) {
                $closedAt = $this->formatTimestamp($this->parseTimestamp((string) $existingLead['closed_at']));
            } else {
                $closedAt = $this->formatTimestamp($now);
            }
        }

        $archivedAt    = null;
        $archivedBy    = null;
        $archiveReason = null;

        if ($isClosedStatus) {
            if ($existingLead && ! empty($existingLead['archived_at'])) {
                $archivedAt = $this->formatTimestamp($this->parseTimestamp((string) $existingLead['archived_at']));
            } elseif ($existingLead && ! empty($existingLead['closed_at'])) {
                $archivedAt = $this->formatTimestamp($this->parseTimestamp((string) $existingLead['closed_at']));
            } else {
                $archivedAt = $closedAt ?? $this->formatTimestamp($now);
            }

            $archivedBy    = $existingLead['archived_by'] ?? ($payload['actor_id'] ?? null);
            $archiveReason = in_array($status, $requiredReasonStatuses, true)
                ? ($reason !== '' ? $reason : trim((string) ($existingLead['archive_reason'] ?? '')))
                : null;
            $archiveReason = $archiveReason === '' ? null : $archiveReason;
        }

        $leadType = trim((string) ($payload['lead_type'] ?? ''));
        if ($leadType === '') {
            $leadType = trim((string) ($existingLead['lead_type'] ?? ''));
        }
        if ($leadType === '') {
            $leadType = 'new';
        }

        $followUpTime = trim((string) ($payload['follow_up_time'] ?? ''));
        if (trim((string) ($payload['follow_up'] ?? '')) === '') {
            $followUpTime = '';
        }

        return [
            'tags'          => $this->splitTags((string) ($payload['tags_text'] ?? '')),
            'lead_type'     => $leadType,
            'follow_up_time' => $followUpTime !== '' ? $followUpTime : null,
            'closed_at'     => $closedAt,
            'archived_at'   => $archivedAt,
            'archived_by'   => $archivedBy,
            'archive_reason' => $archiveReason,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function leadFollowUpPlan(array $payload): array
    {
        $lead           = is_array($payload['lead'] ?? null) ? $payload['lead'] : [];
        $closedStatuses = $this->normalizeStringArray($payload['closed_statuses'] ?? []);
        $isClosedStatus = in_array(trim((string) ($lead['status'] ?? '')), $closedStatuses, true);
        $followUpAtRaw  = trim((string) ($lead['follow_up_at'] ?? ''));
        $followUpAt     = $followUpAtRaw !== '' ? $this->parseTimestamp($followUpAtRaw) : null;

        $currentSignature = null;
        if ($followUpAt) {
            $currentSignature = ((string) ($lead['owner_id'] ?? '')) . '|' . $followUpAt->format('Y-m-d H:i');
        }

        $previousSignature = trim((string) ($payload['previous_signature'] ?? ''));
        if ($previousSignature !== '' && $currentSignature !== null && $previousSignature === $currentSignature && ! $isClosedStatus) {
            return [
                'current_signature'            => $currentSignature,
                'should_skip'                  => true,
                'delete_notification_owner_ids' => [],
                'should_notify_owner'          => false,
                'should_queue_mail'            => false,
            ];
        }

        $deleteOwnerIds = [];
        foreach ([$payload['previous_owner_id'] ?? null, $lead['owner_id'] ?? null] as $ownerId) {
            if (! is_numeric($ownerId)) {
                continue;
            }
            $ownerId = (int) $ownerId;
            if ($ownerId > 0 && ! in_array($ownerId, $deleteOwnerIds, true)) {
                $deleteOwnerIds[] = $ownerId;
            }
        }

        $todayStart = $this->parseTimestamp((string) ($payload['today_start'] ?? ''));
        $now        = $this->parseTimestamp((string) ($payload['now'] ?? ''));

        if ($isClosedStatus || ! $followUpAt || ! is_numeric($lead['owner_id'] ?? null) || $followUpAt < $todayStart) {
            return [
                'current_signature'            => $currentSignature,
                'should_skip'                  => false,
                'delete_notification_owner_ids' => $deleteOwnerIds,
                'should_notify_owner'          => false,
                'should_queue_mail'            => false,
            ];
        }

        return [
            'current_signature'            => $currentSignature,
            'should_skip'                  => false,
            'delete_notification_owner_ids' => $deleteOwnerIds,
            'should_notify_owner'          => true,
            'should_queue_mail'            => trim((string) ($lead['owner_email'] ?? '')) !== '' && $followUpAt > $now,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function leadFilterPlan(array $payload): array
    {
        $filters         = is_array($payload['filters'] ?? null) ? $payload['filters'] : [];
        $allowOwnerFilter = (bool) ($payload['allow_owner_filter'] ?? false);
        $statusValues    = $this->normalizeStringArray($payload['status_values'] ?? []);
        $closedStatuses  = $this->normalizeStringArray($payload['closed_statuses'] ?? []);
        $priorities      = $this->normalizeStringArray($payload['priorities'] ?? []);
        $leadTypes       = $this->normalizeStringArray($payload['lead_types'] ?? []);
        $summaryScopes   = $this->normalizeStringArray($payload['summary_scopes'] ?? []);
        $openStatusFilter = trim((string) ($payload['open_status_filter'] ?? ''));
        $timezone        = new DateTimeZone((string) ($payload['timezone'] ?? 'UTC'));
        $entryTimezone   = new DateTimeZone((string) ($payload['entry_timezone'] ?? 'UTC'));
        $now             = $this->parseTimestamp((string) ($payload['now'] ?? ''));
        $today           = $now->setTimezone($timezone)->format('Y-m-d');

        $q      = trim((string) ($filters['q'] ?? ''));
        $tokens = array_values(array_filter(preg_split('/\s+/', $q ?: '') ?: []));
        if (count($tokens) <= 1) {
            $tokens = [];
        }

        $status      = trim((string) ($filters['status'] ?? ''));
        $statusMode  = null;
        $statusValue = null;
        if ($status === $openStatusFilter) {
            $statusMode = 'open';
        } elseif (in_array($status, $statusValues, true)) {
            $statusMode  = 'exact';
            $statusValue = $status;
        }

        $priority = trim((string) ($filters['priority'] ?? ''));
        if (! in_array($priority, $priorities, true)) {
            $priority = null;
        }

        $leadType = trim((string) ($filters['lead_type'] ?? ''));
        if (! in_array($leadType, $leadTypes, true)) {
            $leadType = null;
        }

        $ownerMode   = null;
        $ownerId     = null;
        $ownerFilter = trim((string) ($filters['owner_id'] ?? ''));
        if ($allowOwnerFilter && $ownerFilter === 'unassigned') {
            $ownerMode = 'unassigned';
        } elseif ($allowOwnerFilter && ctype_digit($ownerFilter)) {
            $ownerMode = 'exact';
            $ownerId   = (int) $ownerFilter;
        }

        $campaign = trim((string) ($filters['campaign'] ?? ''));
        if ($campaign === '') {
            $campaign = null;
        }

        $followUpScope = trim((string) ($filters['follow_up_scope'] ?? ''));
        if (! in_array($followUpScope, ['today', 'upcoming', 'overdue', 'none'], true)) {
            $followUpScope = null;
        }

        $summaryScope = trim((string) ($filters['summary_scope'] ?? ''));
        if (! $allowOwnerFilter || ! in_array($summaryScope, $summaryScopes, true)) {
            $summaryScope = null;
        }

        return [
            'search_term'        => $q,
            'search_tokens'      => $tokens,
            'status_mode'        => $statusMode,
            'status_value'       => $statusValue,
            'closed_statuses'    => $closedStatuses,
            'priority'           => $priority,
            'lead_type'          => $leadType,
            'owner_mode'         => $ownerMode,
            'owner_id'           => $ownerId,
            'campaign'           => $campaign,
            'entry_from_datetime' => $this->normalizeEntryDate((string) ($filters['entry_from'] ?? ''), $entryTimezone, $timezone, false),
            'entry_to_datetime'  => $this->normalizeEntryDate((string) ($filters['entry_to'] ?? ''), $entryTimezone, $timezone, true),
            'follow_up_scope'    => $followUpScope,
            'today'              => $today,
            'summary_scope'      => $summaryScope,
        ];
    }

    private function normalizeEntryDate(string $value, DateTimeZone $entryTimezone, DateTimeZone $appTimezone, bool $endOfDay): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('Y-m-d', $value, $entryTimezone);
        if (! $date || $date->format('Y-m-d') !== $value) {
            return null;
        }

        $date = $endOfDay ? $date->setTime(23, 59, 59) : $date->setTime(0, 0, 0);

        return $date->setTimezone($appTimezone)->format('Y-m-d H:i:s');
    }

    /**
     * @return string[]
     */
    private function normalizeStringArray(mixed $values): array
    {
        if (! is_array($values)) {
            return [];
        }

        return array_values(array_map(
            static fn (mixed $value): string => trim((string) $value),
            $values
        ));
    }

    /**
     * @return string[]
     */
    private function splitTags(string $tags): array
    {
        return array_values(array_filter(array_map(
            static fn (string $tag): string => trim($tag),
            explode(',', $tags)
        )));
    }

    private function parseTimestamp(string $value): DateTimeImmutable
    {
        $value = trim($value);
        foreach ([DATE_RFC3339, 'Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d'] as $format) {
            $parsed = DateTimeImmutable::createFromFormat($format, $value);
            if ($parsed instanceof DateTimeImmutable) {
                return $parsed;
            }
        }

        throw $this->engineError('invalid_timestamp', 'Invalid timestamp.');
    }

    private function formatTimestamp(DateTimeImmutable $value): string
    {
        return $value->format('Y-m-d H:i:s');
    }

    private function engineError(string $code, string $message, ?array $details = null): EngineFailure
    {
        return new EngineFailure($code, $message, $details);
    }
}

final class EngineFailure extends \RuntimeException
{
    public function __construct(
        public string $engineCode,
        string $message,
        public ?array $details = null,
    ) {
        parent::__construct($message);
    }
}
