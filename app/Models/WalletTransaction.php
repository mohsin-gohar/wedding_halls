<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WalletTransaction extends Model
{
    use HasUuids;

    protected $table = 'wallet_transactions';

    protected $fillable = [
        'tenant_id', 'vendor_wallet_id', 'type', 'source', 'amount',
        'balance_after', 'service_booking_id', 'vendor_payout_id', 'reference', 'note',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'balance_after' => 'decimal:2',
    ];

    public const TYPES = ['CREDIT', 'DEBIT'];

    public const SOURCES = [
        'BOOKING_PAYMENT', 'COMMISSION', 'PAYOUT', 'REFUND', 'ADJUSTMENT', 'SUBSCRIPTION',
        // Config-gated commission withholding (disabled by default).
        'COMMISSION_WITHHOLDING', 'COMMISSION_WITHHOLDING_RELEASE',
        // Config-gated referral rewards (disabled by default).
        'REFERRAL_REWARD',
    ];

    /** @param Builder<WalletTransaction> $query */
    public function scopeInLedgerOrder(Builder $query): Builder
    {
        // A settlement can post credit and debit in the same DB second.
        // Time-ordered UUIDs break timestamp ties without changing any balances.
        return $query->orderByDesc('created_at')->orderByDesc('id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(VendorWallet::class, 'vendor_wallet_id');
    }

    public function serviceBooking(): BelongsTo
    {
        return $this->belongsTo(ServiceBooking::class);
    }

    public function payout(): BelongsTo
    {
        return $this->belongsTo(VendorPayout::class, 'vendor_payout_id');
    }
}
