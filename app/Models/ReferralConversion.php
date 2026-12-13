<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReferralConversion extends Model
{
    use HasUuids;

    public const STATUS_PENDING = 'PENDING';

    public const STATUS_QUALIFIED = 'QUALIFIED';

    public const STATUS_REJECTED = 'REJECTED';

    public const STATUS_REVERSED = 'REVERSED';

    protected $fillable = [
        'referral_id', 'referred_user_id', 'referred_tenant_id',
        'conversion_type', 'status', 'source', 'identity_hash',
        'attribution', 'converted_at', 'qualified_at', 'rejected_at', 'rejection_reason',
    ];

    protected $casts = [
        'attribution' => 'array',
        'converted_at' => 'datetime',
        'qualified_at' => 'datetime',
        'rejected_at' => 'datetime',
    ];

    public function referral(): BelongsTo
    {
        return $this->belongsTo(Referral::class);
    }

    public function referredUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_user_id')->withTrashed();
    }

    public function referredTenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'referred_tenant_id');
    }
}
