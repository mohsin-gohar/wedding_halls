<?php

namespace Tests\Feature;

use App\Models\PlatformSetting;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\VendorCategory;
use App\Services\CommissionRateService;
use App\Services\ServiceBookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommissionRateServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // This suite exercises the stored-rate precedence ladder itself, which
        // only applies while platform billing is on. The permanent billing-off
        // behaviour (every rate resolves to 0) is pinned separately by
        // FreeLaunchNoCommissionPolicyTest.
        config(['platform.billing_enabled' => true]);
    }

    private function tenant(array $attributes = []): Tenant
    {
        return Tenant::create(array_merge([
            'name' => 'Rate Vendor '.uniqid(),
            'slug' => 'rate-vendor-'.uniqid(),
            'email' => 'rate-vendor-'.uniqid().'@example.pk',
            'city' => 'Lahore',
            'currency' => 'PKR',
            'verification_status' => 'APPROVED',
            'is_active' => true,
            'commission_rate' => 20.00,
        ], $attributes));
    }

    public function test_subscription_plan_commission_rate_applies_when_not_overridden(): void
    {
        $plan = SubscriptionPlan::create([
            'name' => 'Commission Plan',
            'slug' => 'commission-plan-'.uniqid(),
            'price_monthly' => 1000,
            'price_yearly' => 10000,
            'max_halls' => 1,
            'max_staff' => 3,
            'max_monthly_bookings' => 10,
            'commission_rate' => 12.50,
        ]);

        $tenant = $this->tenant(['subscription_plan_id' => $plan->id]);
        $service = app(CommissionRateService::class);

        $this->assertEqualsWithDelta(0.125, $service->forTenant($tenant), 0.0001);
    }

    public function test_individual_tenant_override_wins_over_everything(): void
    {
        PlatformSetting::set('marketplace.commission.default_rate', 0.05);
        PlatformSetting::set('marketplace.commission.category.catering', 11);
        PlatformSetting::set('marketplace.commission.booking_type.DATE_EVENT', 13);

        $plan = SubscriptionPlan::create([
            'name' => 'P', 'slug' => 'p-'.uniqid(), 'price_monthly' => 1, 'price_yearly' => 1,
            'max_halls' => 1, 'max_staff' => 1, 'max_monthly_bookings' => 1, 'commission_rate' => 14,
        ]);

        $tenant = $this->tenant([
            'subscription_plan_id' => $plan->id,
            'commission_rate' => 30.00,
            'commission_rate_override' => true,
        ]);

        $this->assertEqualsWithDelta(0.30, app(CommissionRateService::class)->forTenant($tenant, 'catering', 'DATE_EVENT'), 0.0001);
    }

    public function test_booking_type_override_wins_over_category_and_plan(): void
    {
        PlatformSetting::set('marketplace.commission.category.catering', 11);
        PlatformSetting::set('marketplace.commission.booking_type.DATE_EVENT', 13);

        $plan = SubscriptionPlan::create([
            'name' => 'P', 'slug' => 'p-'.uniqid(), 'price_monthly' => 1, 'price_yearly' => 1,
            'max_halls' => 1, 'max_staff' => 1, 'max_monthly_bookings' => 1, 'commission_rate' => 14,
        ]);

        $tenant = $this->tenant(['subscription_plan_id' => $plan->id]);

        $this->assertEqualsWithDelta(0.13, app(CommissionRateService::class)->forTenant($tenant, 'catering', 'DATE_EVENT'), 0.0001);
    }

    public function test_category_override_wins_over_plan(): void
    {
        PlatformSetting::set('marketplace.commission.category.catering', 11);

        $plan = SubscriptionPlan::create([
            'name' => 'P', 'slug' => 'p-'.uniqid(), 'price_monthly' => 1, 'price_yearly' => 1,
            'max_halls' => 1, 'max_staff' => 1, 'max_monthly_bookings' => 1, 'commission_rate' => 14,
        ]);

        $tenant = $this->tenant(['subscription_plan_id' => $plan->id]);

        $this->assertEqualsWithDelta(0.11, app(CommissionRateService::class)->forTenant($tenant, 'catering', 'DATE_EVENT'), 0.0001);
    }

    public function test_legacy_per_tenant_rate_applies_without_plan_or_overrides(): void
    {
        $tenant = $this->tenant(['commission_rate' => 50.00]);

        $this->assertEqualsWithDelta(0.50, app(CommissionRateService::class)->forTenant($tenant), 0.0001);
    }

    public function test_global_default_applies_when_nothing_else_is_configured(): void
    {
        PlatformSetting::set('marketplace.commission.default_rate', 0.07);
        $tenant = $this->tenant(['commission_rate' => 0]);

        $this->assertEqualsWithDelta(0.07, app(CommissionRateService::class)->forTenant($tenant), 0.0001);
    }

    public function test_rates_are_clamped_and_fractional_or_percent_forms_are_accepted(): void
    {
        $service = app(CommissionRateService::class);

        $this->assertSame(0.5, $service->normalize(50));
        $this->assertSame(0.05, $service->normalize(0.05));
        $this->assertSame(0.0, $service->normalize(-3));
        $this->assertNull($service->normalize(null));
        $this->assertNull($service->normalize('abc'));

        $tenant = $this->tenant(['commission_rate' => 99, 'commission_rate_override' => true]);
        $this->assertLessThanOrEqual(0.95, $service->forTenant($tenant));
    }

    public function test_vendor_category_slug_is_derived_from_tenant_relation(): void
    {
        $category = VendorCategory::create([
            'name' => 'Catering '.uniqid(),
            'slug' => 'catering-test',
            'is_active' => true,
            'booking_mode' => 'DATE_EVENT',
        ]);

        PlatformSetting::set('marketplace.commission.category.catering-test', 9);

        // ServiceBookingService derives category + booking type from tenant.
        $tenant = $this->tenant(['vendor_category_id' => $category->id]);
        $service = app(ServiceBookingService::class);

        $this->assertEqualsWithDelta(0.09, $service->commissionRateFor($tenant->fresh()->load('vendorCategory')), 0.0001);
    }
}
