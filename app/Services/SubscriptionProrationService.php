<?php

namespace App\Services;

use App\Models\SubscriptionPlan;
use App\Models\SubscriptionProrationCredit;
use Carbon\Carbon;

/**
 * Opt-in proration for mid-cycle subscription changes.
 *
 * The platform's cash-verified plan-change flow activates the new plan at the
 * end of the already-paid period. There is then no overlapping time and no
 * credit is due, so this service is a no-op unless an owner explicitly opts in
 * via SUBSCRIPTION_PRORATION_ENABLED=true. All monetary values are handled as
 * integer minor units (PKR cents) to avoid float drift.
 */
class SubscriptionProrationService
{
    /**
     * Master gate: no credit is computed, persisted or applied while false.
     */
    public function isEnabled(): bool
    {
        return (bool) config('subscription.proration.enabled', false);
    }

    /**
     * Compute (and, when enabled, idempotently persist) the credit for the
     * portion of the old paid period that is also covered by the new period.
     *
     * Returns a zero credit, without any database write, when the feature is
     * disabled, when any period boundary is missing, or when the periods do
     * not overlap (the legacy deferred-activation case).
     *
     * @return array<string, mixed>
     */
    public function creditForChange(
        ?SubscriptionPlan $fromPlan,
        ?string $fromBillingCycle,
        ?Carbon $oldPeriodStart,
        ?Carbon $oldPeriodEnd,
        ?Carbon $newPeriodStart,
        ?Carbon $newPeriodEnd,
        ?string $paymentId = null,
        ?string $tenantId = null,
    ): array {
        $policy = $this->policy();

        if (! $policy['enabled'] || ! $fromPlan || ! $oldPeriodStart || ! $oldPeriodEnd || ! $newPeriodStart || ! $newPeriodEnd) {
            return $this->zeroResult($policy, 'disabled_or_incomplete');
        }

        $periodSeconds = $oldPeriodEnd->getTimestamp() - $oldPeriodStart->getTimestamp();
        if ($periodSeconds <= 0) {
            return $this->zeroResult($policy, 'invalid_period');
        }

        $overlapStart = max($oldPeriodStart->getTimestamp(), $newPeriodStart->getTimestamp());
        $overlapEnd = min($oldPeriodEnd->getTimestamp(), $newPeriodEnd->getTimestamp());
        $overlapSeconds = $overlapEnd - $overlapStart;

        if ($overlapSeconds <= 0) {
            // Deferred activation: the new period begins when the old one
            // ends. Nothing was paid twice, so nothing is credited.
            return $this->zeroResult($policy, 'no_overlap');
        }

        $rateMinor = $this->priceInMinorUnits($fromPlan, (string) $fromBillingCycle);
        if ($rateMinor <= 0) {
            return $this->zeroResult($policy, 'no_rate');
        }

        $rawCreditMinor = (int) round($rateMinor * ($overlapSeconds / $periodSeconds));

        // credit_rounding is expressed in major-unit decimal places; coarser
        // settings round to a larger minor-unit granularity.
        $decimals = max(0, min(2, (int) $policy['credit_rounding']));
        $granularity = (int) (10 ** (2 - $decimals));
        $creditMinor = (int) (round($rawCreditMinor / $granularity) * $granularity);

        if ($creditMinor < 0) {
            $creditMinor = 0;
        }

        $result = [
            'enabled' => true,
            'credit_minor' => $creditMinor,
            'credit' => round($creditMinor / 100, 2),
            'rate_minor' => $rateMinor,
            'overlap_seconds' => $overlapSeconds,
            'period_seconds' => $periodSeconds,
            'rounding_decimals' => $decimals,
            'minimum_charge' => round(max(0.0, (float) $policy['minimum_charge']), 2),
            'reason' => 'overlap_credited',
            'credit_id' => null,
            'created' => false,
        ];

        if ($creditMinor <= 0) {
            $result['reason'] = 'credit_rounded_to_zero';

            return $result;
        }

        $ledgerKey = $this->ledgerKey(
            $tenantId,
            $paymentId,
            $fromPlan,
            (string) $fromBillingCycle,
            $oldPeriodStart,
            $oldPeriodEnd,
            $newPeriodStart,
            $newPeriodEnd
        );

        $ledger = SubscriptionProrationCredit::firstOrCreate(
            ['ledger_key' => $ledgerKey],
            [
                'tenant_id' => $tenantId,
                'subscription_payment_id' => $paymentId,
                'from_plan_id' => $fromPlan->id,
                'from_billing_cycle' => strtoupper((string) $fromBillingCycle),
                'old_period_start' => $oldPeriodStart,
                'old_period_end' => $oldPeriodEnd,
                'new_period_start' => $newPeriodStart,
                'new_period_end' => $newPeriodEnd,
                'rate_minor' => $rateMinor,
                'credit_minor' => $creditMinor,
                'credit' => $result['credit'],
                'policy' => $policy,
            ]
        );

        $result['credit_id'] = (string) $ledger->id;
        $result['created'] = $ledger->wasRecentlyCreated;

        return $result;
    }

    /**
     * Net amount due after an already-computed credit. Disabled by default:
     * returns the untouched amount so existing money math is unchanged.
     *
     * When enabled, the configured minimum charge is a floor on the net: the
     * credit is capped so the net never falls below it and never increases the
     * amount charged.
     */
    public function netAmountDue(float $amount, int $creditMinor): float
    {
        $amount = round(max(0.0, $amount), 2);

        if (! $this->isEnabled() || $creditMinor <= 0) {
            return $amount;
        }

        $floor = round(max(0.0, (float) config('subscription.proration.minimum_charge', 0)), 2);
        $credit = min($creditMinor / 100, max(0.0, $amount - $floor));

        return round(max(0.0, $amount - $credit), 2);
    }

    /** @return array{enabled: bool, credit_rounding: int, minimum_charge: float} */
    private function policy(): array
    {
        return [
            'enabled' => $this->isEnabled(),
            'credit_rounding' => (int) config('subscription.proration.credit_rounding', 2),
            'minimum_charge' => (float) config('subscription.proration.minimum_charge', 0),
        ];
    }

    /**
     * @param  array<string, mixed>  $policy
     * @return array<string, mixed>
     */
    private function zeroResult(array $policy, string $reason): array
    {
        return [
            'enabled' => (bool) $policy['enabled'],
            'credit_minor' => 0,
            'credit' => 0.0,
            'rate_minor' => 0,
            'overlap_seconds' => 0,
            'period_seconds' => 0,
            'rounding_decimals' => max(0, min(2, (int) $policy['credit_rounding'])),
            'minimum_charge' => round(max(0.0, (float) $policy['minimum_charge']), 2),
            'reason' => $reason,
            'credit_id' => null,
            'created' => false,
        ];
    }

    private function priceInMinorUnits(SubscriptionPlan $plan, string $billingCycle): int
    {
        $price = match (strtoupper($billingCycle)) {
            'WEEKLY' => $plan->price_weekly ?? 0,
            'YEARLY' => $plan->price_yearly ?? 0,
            default => $plan->price_monthly ?? 0,
        };

        return max(0, (int) round(((float) $price) * 100));
    }

    private function ledgerKey(
        ?string $tenantId,
        ?string $paymentId,
        SubscriptionPlan $plan,
        string $billingCycle,
        Carbon $oldStart,
        Carbon $oldEnd,
        Carbon $newStart,
        Carbon $newEnd
    ): string {
        return hash('sha256', implode('|', [
            $tenantId ?? 'none',
            $paymentId ?? 'none',
            (string) $plan->id,
            strtoupper($billingCycle),
            $oldStart->getTimestamp(),
            $oldEnd->getTimestamp(),
            $newStart->getTimestamp(),
            $newEnd->getTimestamp(),
        ]));
    }
}
