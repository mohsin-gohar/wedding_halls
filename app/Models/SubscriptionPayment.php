<?php

namespace App\Models;

use App\Concerns\GuardsCashOnlyMethod;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionPayment extends Model
{
    use GuardsCashOnlyMethod, HasFactory, HasUuids;

    protected $fillable = [
        'tenant_id',
        'subscription_plan_id',
        'billing_cycle',
        'amount',
        'payment_method',
        'transaction_reference',
        'proof_attachment',
        'status',
        'lifecycle_state',
        'change_type',
        'notes',
        'approved_by_user_id',
        'approved_at',
        'requested_at',
        'rejected_at',
        'applied_at',
        'effective_at',
        'requested_effective_at',
        'approved_effective_at',
        'previous_subscription_plan_id',
    ];

    protected $casts = [
        'amount' => 'float',
        'approved_at' => 'datetime',
        'requested_at' => 'datetime',
        'rejected_at' => 'datetime',
        'applied_at' => 'datetime',
        'effective_at' => 'datetime',
        'requested_effective_at' => 'datetime',
        'approved_effective_at' => 'datetime',
    ];

    protected function cashOnlyMethodField(): string
    {
        return 'payment_method';
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    public function previousPlan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'previous_subscription_plan_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }
}
