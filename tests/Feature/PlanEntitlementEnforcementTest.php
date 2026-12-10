<?php

namespace Tests\Feature;

use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Plan entitlements are enforced server-side only when SaaS billing is enabled;
 * during the free launch no paid feature is locked and legacy tenants without a
 * plan stay unrestricted (backward compatible).
 */
class PlanEntitlementEnforcementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function tenantWithPlan(bool $kitchen, bool $accounting, bool $customWebsite = false): Tenant
    {
        $plan = SubscriptionPlan::create([
            'name' => 'Entitlement Plan '.uniqid(),
            'slug' => 'entitlement-plan-'.uniqid(),
            'price_monthly' => 5000,
            'price_yearly' => 50000,
            'max_halls' => 1,
            'max_staff' => 3,
            'max_monthly_bookings' => 20,
            'has_kitchen_kot' => $kitchen,
            'has_accounting_reports' => $accounting,
            'has_custom_domain' => $customWebsite,
            'has_whatsapp_automation' => false,
        ]);

        return Tenant::create([
            'name' => 'Entitled Vendor '.uniqid(),
            'slug' => 'entitled-vendor-'.uniqid(),
            'email' => 'entitled-'.uniqid().'@example.pk',
            'city' => 'Lahore',
            'currency' => 'PKR',
            'subscription_plan_id' => $plan->id,
            'verification_status' => 'APPROVED',
            'subscription_status' => 'ACTIVE',
            'subscription_expires_at' => now()->addYear(),
            'is_active' => true,
        ]);
    }

    public function test_free_launch_never_locks_paid_features(): void
    {
        config(['platform.billing_enabled' => false]);

        $tenant = $this->tenantWithPlan(false, false);

        $this->assertTrue($tenant->planAllows('kitchen_kot'));
        $this->assertTrue($tenant->planAllows('accounting_reports'));
        $this->assertTrue($tenant->planAllows('custom_website'));
        $this->assertTrue($tenant->planAllows('whatsapp_automation'));
    }

    public function test_billing_enabled_enforces_plan_flags(): void
    {
        config(['platform.billing_enabled' => true]);

        $restricted = $this->tenantWithPlan(false, false);
        $this->assertFalse($restricted->planAllows('kitchen_kot'));
        $this->assertFalse($restricted->planAllows('accounting_reports'));
        $this->assertFalse($restricted->planAllows('custom_website'));

        $allowed = $this->tenantWithPlan(true, true, true);
        $this->assertTrue($allowed->planAllows('kitchen_kot'));
        $this->assertTrue($allowed->planAllows('accounting_reports'));
        $this->assertTrue($allowed->planAllows('custom_website'));
    }

    public function test_no_plan_is_unrestricted(): void
    {
        config(['platform.billing_enabled' => true]);

        $tenant = Tenant::create([
            'name' => 'Legacy No Plan '.uniqid(),
            'slug' => 'legacy-no-plan-'.uniqid(),
            'email' => 'legacy-'.uniqid().'@example.pk',
            'city' => 'Lahore',
            'currency' => 'PKR',
            'verification_status' => 'APPROVED',
            'subscription_status' => 'ACTIVE',
            'subscription_expires_at' => now()->addYear(),
            'is_active' => true,
        ]);

        $this->assertTrue($tenant->planAllows('kitchen_kot'));
        $this->assertTrue($tenant->planAllows('accounting_reports'));
        $this->assertTrue($tenant->planAllows('custom_website'));
    }

    public function test_report_export_is_forbidden_when_plan_lacks_accounting_reports(): void
    {
        config(['platform.billing_enabled' => true]);

        $tenant = $this->tenantWithPlan(true, false);
        $owner = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'ROLE_TENANT_OWNER',
            'status' => 'ACTIVE',
        ]);

        $this->actingAs($owner)->get(route('reports.payments.export'))->assertForbidden();

        $tenant2 = $this->tenantWithPlan(true, true);
        $owner2 = User::factory()->create([
            'tenant_id' => $tenant2->id,
            'role' => 'ROLE_TENANT_OWNER',
            'status' => 'ACTIVE',
        ]);

        $this->actingAs($owner2)->get(route('reports.payments.export'))->assertOk();
    }
}
