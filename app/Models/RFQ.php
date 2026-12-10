<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Request for Quotation.
 *
 * Canonical schema (legacy core + additive extensions):
 *   client_id (requesting customer), tenant_id (invited/owning vendor),
 *   vendor_category_id, title, event_date, city, guest_count,
 *   budget_range, requirements, preferences, status, response_deadline_days.
 *
 * Canonical statuses: DRAFT -> OPEN/PUBLISHED -> AWARDED | CLOSED | CANCELLED.
 * Uppercase is the only accepted form; legacy lowercase rows are normalised on
 * read so no historical data is rewritten.
 */
class RFQ extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'DRAFT';

    public const STATUS_OPEN = 'OPEN';

    public const STATUS_PUBLISHED = 'PUBLISHED';

    public const STATUS_CLOSED = 'CLOSED';

    public const STATUS_AWARDED = 'AWARDED';

    public const STATUS_CANCELLED = 'CANCELLED';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_OPEN,
        self::STATUS_PUBLISHED,
        self::STATUS_CLOSED,
        self::STATUS_AWARDED,
        self::STATUS_CANCELLED,
    ];

    protected $table = 'rfqs';

    protected $fillable = [
        'client_id',
        'tenant_id',
        'vendor_category_id',
        'title',
        'event_date',
        'city',
        'guest_count',
        'budget_range',
        'requirements',
        'status',
        'preferences',
        'response_deadline_days',
        'awarded_bid_id',
    ];

    protected $casts = [
        'budget_range' => 'string',
        'requirements' => 'string',
        'preferences' => 'array',
        'status' => 'string',
        'event_date' => 'date',
        'guest_count' => 'integer',
        'response_deadline_days' => 'integer',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function vendorCategory(): BelongsTo
    {
        return $this->belongsTo(VendorCategory::class);
    }

    public function targets(): HasMany
    {
        return $this->hasMany(RfqTarget::class, 'rfq_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(User::class, 'client_id')->withTrashed();
    }

    /** Alias of client() for API/legacy callers that use the customer name. */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'client_id')->withTrashed();
    }

    public function bids(): HasMany
    {
        return $this->hasMany(RFQBid::class, 'rfq_id');
    }

    public function awardedBid(): BelongsTo
    {
        return $this->belongsTo(RFQBid::class, 'awarded_bid_id');
    }

    /** Normalised uppercase status (historical lowercase rows are not rewritten). */
    public function normalizedStatus(): string
    {
        return strtoupper((string) $this->status);
    }

    public function isOpen(): bool
    {
        return in_array($this->normalizedStatus(), [self::STATUS_OPEN, self::STATUS_PUBLISHED], true);
    }

    public function isDraft(): bool
    {
        return $this->normalizedStatus() === self::STATUS_DRAFT;
    }

    public function isAwarded(): bool
    {
        return $this->normalizedStatus() === self::STATUS_AWARDED;
    }

    public function isCancelled(): bool
    {
        return $this->normalizedStatus() === self::STATUS_CANCELLED;
    }

    public function isClosed(): bool
    {
        return in_array($this->normalizedStatus(), [
            self::STATUS_CLOSED,
            self::STATUS_AWARDED,
            self::STATUS_CANCELLED,
        ], true);
    }

    public function isExpired(): bool
    {
        if (! $this->isOpen() || ! $this->created_at) {
            return false;
        }

        $deadlineDays = (int) ($this->response_deadline_days ?? 7);
        if ($deadlineDays <= 0) {
            return false;
        }

        return now()->greaterThan($this->created_at->copy()->addDays($deadlineDays));
    }

    public function statusLabel(): string
    {
        return match ($this->normalizedStatus()) {
            self::STATUS_DRAFT => 'Draft',
            self::STATUS_OPEN => 'Open',
            self::STATUS_PUBLISHED => 'Published',
            self::STATUS_CLOSED => 'Closed',
            self::STATUS_AWARDED => 'Awarded',
            self::STATUS_CANCELLED => 'Cancelled',
            default => (string) $this->status,
        };
    }
}
