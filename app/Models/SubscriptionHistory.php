<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionHistory extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'subscription_history';

    protected $fillable = [
        'tenant_id', 'subscription_payment_id', 'event', 'actor_user_id',
        'from_plan_id', 'to_plan_id', 'from_plan_name', 'to_plan_name',
        'from_billing_cycle', 'to_billing_cycle', 'from_status', 'to_status',
        'previous_expires_at', 'new_expires_at', 'effective_at', 'metadata', 'occurred_at', 'created_at',
    ];

    protected $casts = [
        'metadata' => 'array',
        'previous_expires_at' => 'datetime',
        'new_expires_at' => 'datetime',
        'effective_at' => 'datetime',
        'occurred_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPayment::class, 'subscription_payment_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
