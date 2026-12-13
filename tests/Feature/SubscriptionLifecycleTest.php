<?php

namespace Tests\Feature;

use App\Livewire\AdminDashboard;
use App\Livewire\SubscriptionPortal;
use App\Models\SubscriptionHistory;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SubscriptionLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private function plan(string $name, float $monthly = 1000): SubscriptionPlan
    {
        return SubscriptionPlan::create([
            'name' => $name.' '.uniqid(),
            'slug' => 'plan-'.uniqid(),
            'price_monthly' => $monthly,
            'price_weekly' => $monthly / 4,
            'price_yearly' => $monthly * 10,
            'max_halls' => 1,
            'max_staff' => 3,
            'max_monthly_bookings' => 20,
            'is_active' => true,
        ]);
    }

    private function tenant(SubscriptionPlan $plan): Tenant
    {
        return Tenant::create([
            'name' => 'Subscription Tenant '.uniqid(),
            'slug' => 'subscription-tenant-'.uniqid(),
            'email' => uniqid().'@example.com',
            'phone' => '+923001234567',
            'address' => 'Test',
            'subscription_plan_id' => $plan->id,
            'subscription_plan' => $plan->name,
            'subscription_status' => 'ACTIVE',
            'billing_cycle' => 'MONTHLY',
            'subscription_expires_at' => now()->addDays(10),
            'subscription_starts_at' => now()->subMonth(),
        ]);
    }

    public function test_upgrade_is_pending_until_verified_cash_and_then_applies_with_complete_history_and_idempotency(): void
    {
        config(['platform.billing_enabled' => true]);
        $oldPlan = $this->plan('Basic', 1000);
        $newPlan = $this->plan('Premium', 5000);
        $tenant = $this->tenant($oldPlan);
        $tenant->setRelation('subscriptionPlan', $oldPlan);
        $originalExpiry = $tenant->subscription_expires_at->copy();

        $payment = app(SubscriptionService::class)->upgradeSubscription(
            $tenant,
            $newPlan,
            'CASH',
            'UPGRADE-CASH-1',
            now()->addDays(3)->toDateString(),
        );

        $this->assertNotNull($payment);
        $this->assertSame('PENDING', $payment->status);
        $this->assertSame('UPGRADE_REQUESTED', $payment->lifecycle_state);
        $this->assertSame('UPGRADE', $payment->change_type);
        $this->assertSame($oldPlan->id, $payment->previous_subscription_plan_id);
        $this->assertNotNull($payment->requested_at);
        $this->assertNotNull($payment->requested_effective_at);
        $this->assertSame($oldPlan->id, $tenant->fresh()->subscription_plan_id);
        $this->assertSame($originalExpiry->toDateTimeString(), $tenant->fresh()->subscription_expires_at->toDateTimeString());
        $this->assertTrue(SubscriptionHistory::query()->where('event', 'UPGRADE_REQUESTED')->exists());
        $this->assertTrue(SubscriptionHistory::query()->where('event', 'PAYMENT_PENDING')->exists());
        $this->assertFalse(SubscriptionHistory::query()->where('event', 'PLAN_CHANGE_APPLIED')->exists());

        $admin = User::factory()->create(['role' => 'ROLE_SUPER_ADMIN', 'status' => 'ACTIVE']);
        $component = Livewire::actingAs($admin)->test(AdminDashboard::class);
        $component->call('approveSubscriptionPayment', (string) $payment->id);

        $payment->refresh();
        $tenant->refresh();
        $this->assertSame('APPROVED', $payment->status);
        $this->assertSame('PLAN_CHANGE_APPLIED', $payment->lifecycle_state);
        $this->assertNotNull($payment->approved_at);
        $this->assertNotNull($payment->applied_at);
        $this->assertNotNull($payment->effective_at);
        $this->assertNotNull($payment->approved_effective_at);
        $this->assertSame($newPlan->id, $tenant->subscription_plan_id);
        $this->assertNotNull($tenant->subscription_expires_at);
        $this->assertTrue(SubscriptionHistory::query()->where('event', 'PAYMENT_APPROVED')->exists());
        $this->assertTrue(SubscriptionHistory::query()->where('event', 'UPGRADE_APPROVED')->exists());
        $this->assertTrue(SubscriptionHistory::query()->where('event', 'PLAN_CHANGE_APPLIED')->exists());

        $historyCount = SubscriptionHistory::query()->count();
        $approvedExpiry = $tenant->subscription_expires_at->toDateTimeString();
        $component->call('approveSubscriptionPayment', (string) $payment->id);
        $this->assertSame($historyCount, SubscriptionHistory::query()->count());
        $this->assertSame($approvedExpiry, $tenant->fresh()->subscription_expires_at->toDateTimeString());
    }

    public function test_rejected_payment_never_applies_and_renewal_and_cancellation_are_persisted(): void
    {
        config(['platform.billing_enabled' => true]);
        $plan = $this->plan('Renewal', 2000);
        $tenant = $this->tenant($plan);
        $tenant->setRelation('subscriptionPlan', $plan);
        $admin = User::factory()->create(['role' => 'ROLE_SUPER_ADMIN', 'status' => 'ACTIVE']);

        $renewal = app(SubscriptionService::class)->renewSubscription($tenant, $plan, 'MONTHLY', null, 'CASH', 'RENEW-CASH-1', false, null, now()->addDays(5)->toDateString());
        $this->assertSame('RENEWAL_REQUESTED', $renewal->lifecycle_state);
        $this->assertSame('PENDING', $renewal->status);
        $this->assertTrue(SubscriptionHistory::query()->where('event', 'RENEWAL_REQUESTED')->exists());
        $this->assertTrue(SubscriptionHistory::query()->where('event', 'PAYMENT_PENDING')->exists());

        Livewire::actingAs($admin)->test(AdminDashboard::class)->call('rejectSubscriptionPayment', (string) $renewal->id);
        $renewal->refresh();
        $this->assertSame('REJECTED', $renewal->status);
        $this->assertSame('PAYMENT_REJECTED', $renewal->lifecycle_state);
        $this->assertNull($renewal->approved_at);
        $this->assertNotNull($renewal->rejected_at);
        $this->assertTrue(SubscriptionHistory::query()->where('event', 'RENEWAL_REJECTED')->exists());

        app(SubscriptionService::class)->requestCancellation($tenant, $admin->id);
        $this->assertTrue($tenant->fresh()->cancel_at_period_end);
        $this->assertTrue(SubscriptionHistory::query()->where('event', 'CANCELLATION_REQUESTED')->exists());

        app(SubscriptionService::class)->resumeSubscription($tenant);
        $this->assertFalse($tenant->fresh()->cancel_at_period_end);
    }

    public function test_only_super_admin_can_approve_or_reject_subscription_payments(): void
    {
        config(['platform.billing_enabled' => true]);
        $plan = $this->plan('Auth', 1000);
        $tenant = $this->tenant($plan);
        $tenant->setRelation('subscriptionPlan', $plan);
        $payment = app(SubscriptionService::class)->renewSubscription($tenant, $plan, 'MONTHLY', null, 'CASH', 'AUTH-CASH-1');

        $owner = User::factory()->create(['role' => 'ROLE_TENANT_OWNER', 'status' => 'ACTIVE', 'tenant_id' => $tenant->id]);
        $this->actingAs($owner)->get(route('admin.dashboard'))->assertForbidden();

        $this->assertSame('PENDING', $payment->fresh()->status);
        $this->assertSame($plan->id, $tenant->fresh()->subscription_plan_id);
    }

    public function test_subscription_portal_is_tenant_scoped_and_never_leaks_other_tenant_payments(): void
    {
        config(['platform.billing_enabled' => true]);
        $planA = $this->plan('Scoped Alpha', 1000);
        $planB = $this->plan('Scoped Beta', 2000);
        $tenantA = $this->tenant($planA);
        $tenantB = $this->tenant($planB);
        $tenantA->setRelation('subscriptionPlan', $planA);
        $tenantB->setRelation('subscriptionPlan', $planB);

        $paymentA = app(SubscriptionService::class)->renewSubscription($tenantA, $planA, 'MONTHLY', null, 'CASH', 'SCOPE-A-REF');
        $paymentB = app(SubscriptionService::class)->renewSubscription($tenantB, $planB, 'MONTHLY', null, 'CASH', 'SCOPE-B-REF');

        $ownerA = User::factory()->create(['role' => 'ROLE_TENANT_OWNER', 'status' => 'ACTIVE', 'tenant_id' => $tenantA->id]);

        $component = Livewire::actingAs($ownerA)->test(SubscriptionPortal::class);
        $data = $component->instance()->render()->getData();

        $visiblePaymentIds = collect($data['payments'])->pluck('id')->map(fn ($id): string => (string) $id);
        $this->assertTrue($visiblePaymentIds->contains((string) $paymentA->id));
        $this->assertFalse($visiblePaymentIds->contains((string) $paymentB->id));
        $this->assertTrue(collect($data['history'])->every(
            fn ($history) => (string) $history->tenant_id === (string) $tenantA->id
        ));
        $this->assertNotSame($paymentA->tenant_id, $paymentB->tenant_id);
    }
}
