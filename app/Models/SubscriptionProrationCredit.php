<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Immutable ledger of opt-in proration credits. Rows are only written when
 * subscription.proration.enabled is true and an actual overlap is credited.
 */
class SubscriptionProrationCredit extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'tenant_id',
        'ledger_key',
        'subscription_payment_id',
        'from_plan_id',
        'from_billing_cycle',
        'old_period_start',
        'old_period_end',
        'new_period_start',
        'new_period_end',
        'rate_minor',
        'credit_minor',
        'credit',
        'policy',
    ];

    protected $casts = [
        'rate_minor' => 'integer',
        'credit_minor' => 'integer',
        'credit' => 'float',
        'policy' => 'array',
        'old_period_start' => 'datetime',
        'old_period_end' => 'datetime',
        'new_period_start' => 'datetime',
        'new_period_end' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPayment::class, 'subscription_payment_id');
    }

    public function fromPlan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'from_plan_id');
    }
}
