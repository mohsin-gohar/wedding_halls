<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Durable, idempotent record of a config-gated referral reward.
 *
 * It holds no balance of its own: the money lives in the existing
 * vendor_wallets / wallet_transactions ledger, linked here for traceability.
 */
class ReferralReward extends Model
{
    use HasUuids;

    public const TYPE_FIXED = 'FIXED';

    public const STATUS_ISSUED = 'ISSUED';

    protected $fillable = [
        'conversion_id', 'referral_id', 'referrer_user_id', 'referred_user_id',
        'tenant_id', 'vendor_wallet_id', 'wallet_transaction_id',
        'type', 'amount', 'status', 'note',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    public function conversion(): BelongsTo
    {
        return $this->belongsTo(ReferralConversion::class);
    }

    public function referral(): BelongsTo
    {
        return $this->belongsTo(Referral::class);
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referrer_user_id')->withTrashed();
    }

    public function referredUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_user_id')->withTrashed();
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(VendorWallet::class, 'vendor_wallet_id');
    }

    public function walletTransaction(): BelongsTo
    {
        return $this->belongsTo(WalletTransaction::class, 'wallet_transaction_id');
    }
}
