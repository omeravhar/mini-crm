<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class Lead extends Model
{
    use HasFactory;

    private const ENTRY_TIMEZONE = 'Asia/Jerusalem';

    /**
     * @var array<string, bool>
     */
    private static array $columnSupportCache = [];

    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'phone',
        'company',
        'job_title',
        'website',
        'source',
        'source_platform',
        'source_channel',
        'external_lead_id',
        'external_form_id',
        'external_campaign_id',
        'external_campaign_name',
        'external_ad_id',
        'status',
        'priority',
        'expected_value',
        'interested_in',
        'lead_type',
        'follow_up',
        'follow_up_time',
        'tags',
        'street',
        'zip',
        'city',
        'country',
        'notes',
        'attachment_path',
        'raw_payload',
        'owner_id',
        'created_by',
        'pipeline',
        'stage',
        'visibility',
        'converted_to_customer_at',
        'closed_at',
        'archived_at',
        'archived_by',
        'archive_reason',
        'received_at',
    ];

    protected function casts(): array
    {
        return [
            'owner_id' => 'integer',
            'created_by' => 'integer',
            'archived_by' => 'integer',
            'expected_value' => 'decimal:2',
            'follow_up' => 'date',
            'tags' => 'array',
            'raw_payload' => 'array',
            'converted_to_customer_at' => 'datetime',
            'closed_at' => 'datetime',
            'archived_at' => 'datetime',
            'received_at' => 'datetime',
        ];
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function archiver()
    {
        return $this->belongsTo(User::class, 'archived_by');
    }

    public function customer()
    {
        return $this->hasOne(Customer::class);
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->first_name . ' ' . $this->last_name);
    }

    public function getFollowUpAtAttribute(): ?Carbon
    {
        if (! $this->follow_up) {
            return null;
        }

        $followUpAt = $this->follow_up instanceof Carbon
            ? $this->follow_up->copy()
            : Carbon::parse($this->follow_up, config('app.timezone'));

        if (! $this->follow_up_time) {
            return $followUpAt->startOfDay();
        }

        [$hours, $minutes] = explode(':', substr($this->follow_up_time, 0, 5));

        return $followUpAt->setTime((int) $hours, (int) $minutes);
    }

    public function getFormattedFollowUpAttribute(): ?string
    {
        $followUpAt = $this->follow_up_at;

        if (! $followUpAt) {
            return null;
        }

        return $this->follow_up_time
            ? $followUpAt->format('Y-m-d H:i')
            : $followUpAt->format('Y-m-d');
    }

    public function getEntryAtAttribute(): ?Carbon
    {
        $entryAt = $this->received_at ?? $this->created_at;

        if (! $entryAt) {
            return null;
        }

        $entryAt = $entryAt instanceof Carbon
            ? $entryAt->copy()
            : Carbon::parse($entryAt, config('app.timezone'));

        return $entryAt->timezone(self::ENTRY_TIMEZONE);
    }

    public function getFormattedEntryAtAttribute(): ?string
    {
        return $this->entry_at?->format('Y-m-d H:i');
    }

    public function getFormattedArchivedAtAttribute(): ?string
    {
        return $this->archived_at?->timezone(self::ENTRY_TIMEZONE)->format('Y-m-d H:i');
    }

    public function getCampaignDisplayAttribute(): ?string
    {
        $campaignName = trim((string) ($this->external_campaign_name ?? ''));

        if ($campaignName !== '') {
            return $campaignName;
        }

        $campaignId = trim((string) ($this->external_campaign_id ?? ''));

        return $campaignId !== '' ? $campaignId : null;
    }

    public function getLeadTypeLabelAttribute(): string
    {
        return match ($this->lead_type) {
            'returning' => __('חוזר'),
            default => __('חדש'),
        };
    }
    public function scopeActiveRecords(Builder $query): Builder
    {
        return self::supportsArchivedAtColumn()
            ? $query->whereNull('archived_at')
            : $query;
    }

    public function scopeArchivedRecords(Builder $query): Builder
    {
        return self::supportsArchivedAtColumn()
            ? $query->whereNotNull('archived_at')
            : $query->whereRaw('0 = 1');
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public static function filterLifecycleAttributes(array $attributes): array
    {
        if (! self::supportsClosedAtColumn()) {
            unset($attributes['closed_at']);
        }

        if (! self::supportsArchivedAtColumn()) {
            unset($attributes['archived_at']);
        }

        if (! self::supportsArchivedByColumn()) {
            unset($attributes['archived_by']);
        }

        if (! self::supportsArchiveReasonColumn()) {
            unset($attributes['archive_reason']);
        }

        return $attributes;
    }

    public static function supportsClosedAtColumn(): bool
    {
        return self::supportsColumn('closed_at');
    }

    public static function supportsArchivedAtColumn(): bool
    {
        return self::supportsColumn('archived_at');
    }

    public static function supportsArchivedByColumn(): bool
    {
        return self::supportsColumn('archived_by');
    }

    public static function supportsArchiveReasonColumn(): bool
    {
        return self::supportsColumn('archive_reason');
    }

    private static function supportsColumn(string $column): bool
    {
        $instance = new self();
        $connection = $instance->getConnectionName() ?: config('database.default');
        $cacheKey = $connection.'|'.$instance->getTable().'|'.$column;

        if (! array_key_exists($cacheKey, self::$columnSupportCache)) {
            try {
                self::$columnSupportCache[$cacheKey] = Schema::connection($connection)->hasColumn($instance->getTable(), $column);
            } catch (\Throwable) {
                self::$columnSupportCache[$cacheKey] = false;
            }
        }

        return self::$columnSupportCache[$cacheKey];
    }
}
