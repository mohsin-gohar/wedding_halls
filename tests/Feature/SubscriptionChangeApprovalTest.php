<?php

namespace Tests\Feature;

use App\Livewire\AdminDashboard;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Plan changes are requests until physical CASH is verified and approved.
 * Requesting an upgrade/downgrade must never activate the new plan.
 */
class SubscriptionChangeApprovalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function plan(string $name, float $monthly, float $weekly = 1000, float $yearly = 50000): SubscriptionPlan
    {
        return SubscriptionPlan::create([
            'name' => $name.' '.uniqid(),
            'slug' => 'plan-'.uniqid(),
            'price_monthly' => $monthly,
            'price_weekly' => $weekly,
            'price_yearly' => $yearly,
            'max_halls' => 1,
            'max_staff' => 3,
            'max_monthly_bookings' => 20,
        ]);
    }

    private function tenant(SubscriptionPlan $plan, string $cycle = 'MONTHLY'): Tenant
    {
        $tenant = Tenant::create([
            'name' => 'Change Vendor '.uniqid(),
            'slug' => 'change-vendor-'.uniqid(),
            'email' => 'change-'.uniqid().'@example.pk',
            'city' => 'Lahore',
            'currency' => 'PKR',
            'subscription_plan_id' => $plan->id,
            'subscription_plan' => $plan->name,
            'billing_cycle' => $cycle,
            'subscription_status' => 'ACTIVE',
            'subscription_expires_at' => now()->addDays(20),
            'verification_status' => 'APPROVED',
            'is_active' => true,
        ]);

        User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'ROLE_TENANT_OWNER',
            'status' => 'ACTIVE',
        ]);

        return $tenant;
    }

    public function test_downgrade_request_does_not_change_plan_or_expiry_until_cash_is_approved(): void
    {
        config(['platform.billing_enabled' => true]);
        $planA = $this->plan('Plan A', 10000);
        $planB = $this->plan('Plan B', 4000);
        $tenant = $this->tenant($planA);
        $originalExpiry = $tenant->subscription_expires_at->toDateTimeString();

        $payment = app(SubscriptionService::class)->downgradeSubscription($tenant, $planB, 'CASH', 'DOWN-CASH-1');

        $this->assertNotNull($payment);
        $this->assertSame('PENDING', $payment->status);
        $this->assertSame('CASH', $payment->payment_method);

        $tenant->refresh();
        $this->assertSame($planA->id, $tenant->subscription_plan_id, 'Plan must not change before cash approval.');
        $this->assertSame($originalExpiry, $tenant->subscription_expires_at->toDateTimeString(), 'Expiry must not change before cash approval.');
    }

    public function test_upgrade_request_does_not_change_plan_until_approved(): void
    {
        config(['platform.billing_enabled' => true]);
        $planA = $this->plan('Plan A2', 4000);
        $planB = $this->plan('Plan B2', 12000);
        $tenant = $this->tenant($planA);

        $payment = app(SubscriptionService::class)->upgradeSubscription($tenant, $planB, 'CASH', 'UP-CASH-1');

        $this->assertNotNull($payment);
        $this->assertSame('PENDING', $payment->status);
        $this->assertSame($planA->id, $tenant->fresh()->subscription_plan_id);
    }

    public function test_super_admin_approval_applies_the_plan_after_verified_cash(): void
    {
        config(['platform.billing_enabled' => true]);
        $planA = $this->plan('Plan A3', 4000);
        $planB = $this->plan('Plan B3', 12000);
        $tenant = $this->tenant($planA);

        $payment = app(SubscriptionService::class)->upgradeSubscription($tenant, $planB, 'CASH', 'UP-CASH-2');

        $admin = User::query()->where('role', 'ROLE_SUPER_ADMIN')->firstOrFail();

        Livewire::actingAs($admin)
            ->test(AdminDashboard::class)
            ->call('approveSubscriptionPayment', (string) $payment->id);

        $tenant->refresh();
        $this->assertSame($planB->id, $tenant->subscription_plan_id);
        $this->assertSame('APPROVED', SubscriptionPayment::query()->findOrFail($payment->id)->status);
    }

    public function test_weekly_billing_cycle_uses_weekly_price_not_monthly(): void
    {
        config(['platform.billing_enabled' => true]);
        $planA = $this->plan('Plan A4', 10000, weekly: 1000);
        $planB = $this->plan('Plan B4', 8000, weekly: 2000);
        $tenant = $this->tenant($planA, 'WEEKLY');

        $payment = app(SubscriptionService::class)->downgradeSubscription($tenant, $planB, 'CASH', 'WEEK-CASH-1');

        $this->assertNotNull($payment);
        $this->assertSame('WEEKLY', $payment->billing_cycle);
        $this->assertEqualsWithDelta(2000.0, (float) $payment->amount, 0.01);
    }

    public function test_plan_change_requests_are_blocked_when_billing_disabled(): void
    {
        config(['platform.billing_enabled' => false]);
        $planA = $this->plan('Plan A5', 4000);
        $planB = $this->plan('Plan B5', 12000);
        $tenant = $this->tenant($planA);

        $this->assertNull(app(SubscriptionService::class)->upgradeSubscription($tenant, $planB));
        $this->assertNull(app(SubscriptionService::class)->downgradeSubscription($tenant, $planB));
        $this->assertSame($planA->id, $tenant->fresh()->subscription_plan_id);
    }
}
