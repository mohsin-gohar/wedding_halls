<?php

namespace Tests\Feature;

use App\Models\PlatformSetting;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Services\CommissionRateService;
use App\Services\CommissionWithholdingService;
use App\Services\ServiceBookingService;
use App\Services\SubscriptionProrationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Permanent free-launch policy regression suite.
 *
 * While platform billing is disabled (BILLING_ENABLED=false) the platform
 * must never compute, accrue or withhold any commission, reward, proration
 * credit or deduction - regardless of what rates are stored anywhere in the
 * database. These tests pin that behaviour so a stray seeder, admin setting
 * or refactor can never silently start charging people.
 */
class FreeLaunchNoCommissionPolicyTest extends TestCase
{
    use RefreshDatabase;

    private function tenant(array $attributes = []): Tenant
    {
        return Tenant::create(array_merge([
            'name' => 'Free Launch Vendor '.uniqid(),
            'slug' => 'free-launch-vendor-'.uniqid(),
            'email' => 'free-launch-'.uniqid().'@example.pk',
            'city' => 'Lahore',
            'currency' => 'PKR',
            'verification_status' => 'APPROVED',
            'is_active' => true,
            // Deliberately aggressive stored rate: the policy must win.
            'commission_rate' => 25.00,
            'commission_rate_override' => true,
        ], $attributes));
    }

    public function test_all_paid_money_switches_are_off_by_default(): void
    {
        $this->assertFalse((bool) config('platform.billing_enabled'));
        $this->assertFalse((bool) config('platform.commission.withholding_enabled'));
        $this->assertFalse((bool) config('referral.rewards_enabled'));
        $this->assertFalse((bool) config('subscription.proration.enabled'));

        $this->assertFalse(app(CommissionWithholdingService::class)->isEnabled());
        $this->assertFalse(app(SubscriptionProrationService::class)->isEnabled());
    }

    public function test_commission_rate_is_zero_even_with_stored_rates_when_billing_is_disabled(): void
    {
        config(['platform.billing_enabled' => false]);

        $tenant = $this->tenant();
        SubscriptionPlan::create([
            'name' => 'Plan With Commission',
            'slug' => 'plan-with-commission-'.uniqid(),
            'price_monthly' => 5000,
            'price_yearly' => 50000,
            'max_halls' => 5,
            'max_staff' => 10,
            'max_monthly_bookings' => 100,
            'commission_rate' => 30.00,
            'is_active' => true,
        ]);
        PlatformSetting::set('marketplace.commission.default_rate', 0.15, 'scalar', 'Aggressive demo rate');

        $service = app(CommissionRateService::class);

        // Tenant override, plan rate, category/booking-type overrides and the
        // global default all exist - the free-launch gate still wins.
        $this->assertSame(0.0, $service->forTenant($tenant, 'photography', 'SHIFT_VENUE'));
        $this->assertSame(0.0, $service->forTenant($tenant));
    }

    public function test_commission_rate_is_non_zero_once_billing_is_explicitly_enabled(): void
    {
        config(['platform.billing_enabled' => true]);

        $tenant = $this->tenant();

        // 25% stored tenant override is honoured when billing is on, proving
        // the zero above comes from the policy gate and not from dead config.
        $this->assertSame(0.25, app(CommissionRateService::class)->forTenant($tenant));
    }

    public function test_service_booking_financials_charge_no_commission_when_billing_is_disabled(): void
    {
        config(['platform.billing_enabled' => false]);

        $tenant = $this->tenant();
        $financials = app(ServiceBookingService::class)->calculateFinancials(592000.0, 2000.0, $tenant);

        $this->assertSame(0.0, $financials['commission_amount']);
        $this->assertSame(590000.0, $financials['net_vendor_amount']);
        $this->assertSame(590000.0, $financials['balance_due']);
        // The advance is the customer's own payment to the vendor - it is not
        // a platform charge, so it keeps following the configured percentage.
        $this->assertGreaterThan(0, $financials['advance_amount']);
    }

    public function test_service_booking_financials_take_a_commission_when_billing_is_enabled(): void
    {
        config(['platform.billing_enabled' => true]);

        $tenant = $this->tenant();
        $financials = app(ServiceBookingService::class)->calculateFinancials(592000.0, 0.0, $tenant);

        // 25% of 592,000 - proves the calculation path itself is intact.
        $this->assertSame(148000.0, $financials['commission_amount']);
        $this->assertSame(444000.0, $financials['net_vendor_amount']);
    }

    public function test_commission_accumulation_never_produces_a_charge_while_billing_is_off(): void
    {
        config(['platform.billing_enabled' => false]);

        $tenant = $this->tenant();
        $financials = app(ServiceBookingService::class)->calculateFinancials(100000.0, 0.0, $tenant);

        $this->assertSame(0.0, $financials['commission_amount']);
        $this->assertSame(100000.0, $financials['net_vendor_amount']);
        $this->assertSame(
            0.0,
            round((float) $financials['net_vendor_amount'] - (float) $financials['quoted_amount'] + (float) $financials['discount_amount'], 2),
            'Nothing may be skimmed off the vendor payout while billing is off.'
        );
    }
}
