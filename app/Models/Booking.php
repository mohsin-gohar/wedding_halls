<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Booking extends Model
{
    use HasFactory, HasUuids;

    protected static function booted(): void
    {
        static::creating(function (Booking $booking) {
            if (empty($booking->booking_reference)) {
                $booking->booking_reference = static::generateReference();
            }
        });
    }

    public static function generateReference(): string
    {
        // `uniqid()` is time-derived and can repeat within the same second.
        // Use random bytes and re-check, so a unique index violation is the
        // last line of defence rather than the first (F7).
        do {
            $reference = 'BK-'.strtoupper(now()->format('Ym')).'-'
                .strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
        } while (static::query()->where('booking_reference', $reference)->exists());

        return $reference;
    }

    protected $fillable = [
        'tenant_id',
        'hall_id',
        'package_id',
        'booking_reference',
        'created_by_user_id',
        'customer_id',
        'customer_name',
        'customer_phone',
        'customer_cnic',
        'customer_email',
        'event_type',
        'event_date',
        'slot_type',
        'guest_count',
        'per_head_rate',
        'hall_rent',
        'addons_total',
        'discount_amount',
        'tax_amount',
        'grand_total',
        'advance_paid',
        'balance_due',
        'custom_menu_json',
        'addons_json',
        'status',
        'hold_expires_at',
        'pipeline_stage',
        'crm_stage',
        'notes',
        'commission_rate',
        'commission_amount',
        'commission_reversed_amount',
        'commission_accrued_at',
    ];

    protected $casts = [
        'event_date' => 'date',
        'hold_expires_at' => 'datetime',
        'guest_count' => 'integer',
        'per_head_rate' => 'decimal:2',
        'hall_rent' => 'decimal:2',
        'addons_total' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'grand_total' => 'decimal:2',
        'advance_paid' => 'decimal:2',
        'balance_due' => 'decimal:2',
        'commission_rate' => 'decimal:4',
        'commission_amount' => 'decimal:2',
        'commission_reversed_amount' => 'decimal:2',
        'commission_accrued_at' => 'datetime',
        'custom_menu_json' => 'array',
        'addons_json' => 'array',
    ];

    /**
     * Active CRM placement. Reservation status is authoritative: stale CRM
     * labels cannot show confirmed/completed/cancelled bookings as prospects.
     */
    public function activeCrmStage(): ?string
    {
        $status = strtoupper((string) $this->status);

        if ($status === 'CONFIRMED') {
            return 'CONFIRMED';
        }

        if (! in_array($status, ['INQUIRY', 'HOLD'], true)) {
            return null;
        }

        if (in_array($this->crm_stage, ['NEW_INQUIRY', 'SITE_VISIT', 'QUOTATION'], true)) {
            return $this->crm_stage;
        }

        return $status === 'HOLD' ? 'SITE_VISIT' : 'NEW_INQUIRY';
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function hall(): BelongsTo
    {
        return $this->belongsTo(Hall::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id')->withTrashed();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id')->withTrashed();
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Platform commission on this hall booking. Snapshot rate at accepted;
     * commission becomes earned once the booking has been fully paid.
     */
    public function accrueCommissionIfFullyPaid(): void
    {
        if ($this->commission_accrued_at) {
            return;
        }

        if ((float) ($this->commission_amount ?? 0) <= 0) {
            return;
        }

        if ((float) $this->advance_paid >= ((float) $this->grand_total - 0.009)) {
            $this->commission_accrued_at = Carbon::now();
            $this->save();

            // Append-only financial audit event for the accrual.
            AuditLog::log(
                'HALL_COMMISSION_ACCRUED',
                'Platform commission of PKR '.number_format((float) $this->commission_amount, 2)
                    ." accrued for fully paid booking [{$this->booking_reference}].",
                $this->tenant_id,
                'Booking',
                (string) $this->id
            );
        }
    }

    public function kitchenKot(): HasOne
    {
        return $this->hasOne(KitchenKot::class);
    }

    public function utilityLog(): HasOne
    {
        return $this->hasOne(UtilityLog::class);
    }

    public function rsvps(): HasMany
    {
        return $this->hasMany(GuestRsvp::class);
    }

    public function floorPlan(): HasOne
    {
        return $this->hasOne(FloorPlan::class);
    }

    public function calculateTotal(): float
    {
        $cateringTotal = (float) $this->per_head_rate * (int) $this->guest_count;
        $subtotal = $cateringTotal + (float) $this->hall_rent + (float) $this->addons_total;
        $total = ($subtotal - (float) $this->discount_amount) + (float) $this->tax_amount;

        return max(0, round($total, 2));
    }

    public function updatePaymentBalance(): void
    {
        // Refunds must reduce, never increase, the amount received.
        $paid = (float) $this->payments()
            ->selectRaw("SUM(CASE WHEN payment_type = 'REFUND' THEN -amount ELSE amount END) as net_paid")
            ->value('net_paid');
        $paid = max(0, $paid);
        $this->advance_paid = $paid;
        $this->balance_due = max(0, (float) $this->grand_total - $paid);
        $this->save();
    }
}
