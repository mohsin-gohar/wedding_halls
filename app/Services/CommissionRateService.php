<?php

namespace App\Services;

use App\Models\PlatformSetting;
use App\Models\Tenant;

/**
 * Central, configuration-driven commission rate resolution.
 *
 * Commission percentages are stored as percentage values (20.00 = 20%).
 * Stored fractional rates (0.05 = 5%) are also accepted. Results are
 * returned as fractional rates clamped to [0.0, 0.95].
 *
 * FREE-LAUNCH POLICY: while `platform.billing_enabled` is false the
 * platform charges nothing, so this service resolves to 0.0000 regardless
 * of any stored tenant/plan/category/global rate. Stored rates are only
 * ever consulted once the owner explicitly turns billing on.
 *
 * Precedence (most specific wins; nothing is hardcoded in controllers/UI):
 *   1. Individual tenant/business explicitly configured rate
 *      (tenants.commission_rate with commission_rate_override = true).
 *   2. Booking-type override
 *      (PlatformSetting `marketplace.commission.booking_type.{TYPE}`).
 *   3. Vendor-category override
 *      (PlatformSetting `marketplace.commission.category.{slug}`).
 *   4. Subscription-plan commission rate
 *      (subscription_plans.commission_rate).
 *   5. Legacy per-tenant commission rate
 *      (tenants.commission_rate, no explicit override; historical default).
 *   6. Global default
 *      (PlatformSetting `marketplace.commission.default_rate`, stored as a
 *      fractional rate, default 0.05).
 */
class CommissionRateService
{
    public function forTenant(Tenant $tenant, ?string $categorySlug = null, ?string $bookingType = null): float
    {
        // Free-launch policy: billing disabled => the platform charges no
        // commission at all, so the resolved rate is always zero. Stored
        // tenant/plan/category/global rates are only consulted once the
        // owner explicitly enables platform billing.
        if (! (bool) config('platform.billing_enabled', false)) {
            return 0.0;
        }

        // 1. Individual tenant / business explicitly configured agreement.
        $tenantRate = $this->normalize($tenant->commission_rate ?? null);
        if ($tenant->commission_rate_override && $tenantRate !== null) {
            return $this->clamp($tenantRate);
        }

        // 2. Booking-type specific override.
        if ($bookingType !== null && trim($bookingType) !== '') {
            $key = 'marketplace.commission.booking_type.'.strtoupper(trim($bookingType));
            $value = $this->normalize(PlatformSetting::get($key));
            if ($value !== null) {
                return $this->clamp($value);
            }
        }

        // 3. Vendor-category override.
        if ($categorySlug !== null && trim($categorySlug) !== '') {
            $key = 'marketplace.commission.category.'.strtolower(trim($categorySlug));
            $value = $this->normalize(PlatformSetting::get($key));
            if ($value !== null) {
                return $this->clamp($value);
            }
        }

        // 4. Subscription-plan commission rate.
        $plan = $tenant->subscriptionPlan;
        if ($plan !== null && $plan->commission_rate !== null && is_numeric($plan->commission_rate)) {
            return $this->clamp($this->normalize($plan->commission_rate) ?? 0.0);
        }

        // 5. Legacy per-tenant rate (historical default; no explicit override).
        if ($tenantRate !== null && $tenantRate > 0) {
            return $this->clamp($tenantRate);
        }

        // 6. Global default rate (stored as a fractional rate, e.g. 0.05 = 5%).
        $global = PlatformSetting::get('marketplace.commission.default_rate', 0.05);
        $rate = is_numeric($global) ? (float) $global : 0.05;

        return $this->clamp($rate);
    }

    /**
     * Normalize a stored value into a fractional rate; null when unset/invalid.
     * Values > 1 are treated as percentage (20.00 = 20%); values <= 1 as a fraction.
     */
    public function normalize(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_numeric($value)) {
            return null;
        }

        $rate = (float) $value;

        if ($rate < 0) {
            return 0.0;
        }

        if ($rate > 1) {
            $rate = $rate / 100;
        }

        return $rate;
    }

    private function clamp(float $rate): float
    {
        return min(0.95, max(0.0, $rate));
    }
}
