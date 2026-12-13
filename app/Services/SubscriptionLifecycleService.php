<?php

namespace App\Services;

use App\Models\SubscriptionHistory;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use Carbon\Carbon;

class SubscriptionLifecycleService
{
    /** @param array<string, mixed> $metadata */
    public function record(
        Tenant $tenant,
        string $event,
        ?SubscriptionPayment $payment = null,
        ?SubscriptionPlan $fromPlan = null,
        ?SubscriptionPlan $toPlan = null,
        ?string $fromBillingCycle = null,
        ?string $toBillingCycle = null,
        ?string $fromStatus = null,
        ?string $toStatus = null,
        ?Carbon $previousExpiresAt = null,
        ?Carbon $newExpiresAt = null,
        ?Carbon $effectiveAt = null,
        ?int $actorUserId = null,
        array $metadata = [],
    ): SubscriptionHistory {
        return SubscriptionHistory::create([
            'tenant_id' => $tenant->id,
            'subscription_payment_id' => $payment?->id,
            'event' => $event,
            'actor_user_id' => $actorUserId,
            'from_plan_id' => $fromPlan?->id,
            'to_plan_id' => $toPlan?->id,
            'from_plan_name' => $fromPlan?->name,
            'to_plan_name' => $toPlan?->name,
            'from_billing_cycle' => $fromBillingCycle,
            'to_billing_cycle' => $toBillingCycle,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'previous_expires_at' => $previousExpiresAt,
            'new_expires_at' => $newExpiresAt,
            'effective_at' => $effectiveAt,
            'metadata' => $metadata,
            'occurred_at' => now(),
            'created_at' => now(),
        ]);
    }

    public function requestedEffectiveAt(?Carbon $requestedEffectiveAt = null): Carbon
    {
        // Safe owner-policy fallback: immediate request, applied only after
        // verified cash. No proration or remaining-period credit is invented.
        return $requestedEffectiveAt?->copy() ?? Carbon::now();
    }
}
