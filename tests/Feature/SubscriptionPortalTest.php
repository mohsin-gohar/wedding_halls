<?php

namespace Tests\Feature;

use App\Livewire\SubscriptionPortal;
use App\Models\Notification;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SubscriptionPortalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function tenant(): Tenant
    {
        return Tenant::create([
            'name' => 'Portal Vendor '.uniqid(),
            'slug' => 'portal-vendor-'.uniqid(),
            'email' => 'portal-'.uniqid().'@example.pk',
            'city' => 'Lahore',
            'currency' => 'PKR',
            'verification_status' => 'APPROVED',
            'subscription_status' => 'ACTIVE',
            'subscription_expires_at' => now()->addDays(20),
            'is_active' => true,
        ]);
    }

    private function owner(Tenant $tenant): User
    {
        return User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'ROLE_TENANT_OWNER',
            'status' => 'ACTIVE',
        ]);
    }

    public function test_free_launch_expiry_and_grace_messages_show_no_charge_extension(): void
    {
        config(['platform.billing_enabled' => false, 'mail.default' => 'array', 'services.sms.driver' => 'null']);
        foreach ([1 => 'SUBSCRIPTION_GRACE_PERIOD', 4 => 'SUBSCRIPTION_EXPIRED'] as $days => $type) {
            $tenant = $this->tenant();
            $tenant->update(['subscription_expires_at' => now()->subDays($days)]);
            $owner = $this->owner($tenant);
            $owner->update(['email_notifications_enabled' => false, 'sms_notifications_enabled' => false]);
            app(SubscriptionService::class)->checkAndExpireSubscriptions();
            $notice = Notification::query()->where('user_id', $owner->id)->where('type', $type)->sole();
            $this->assertStringContainsString('platform administrator', $notice->message);
            $this->assertStringContainsString('no-charge extension if eligible', $notice->message);
            $this->assertStringNotContainsString('paid features', $notice->message);
            $this->assertNull($notice->email_sent_at);
            $this->assertNull($notice->sms_sent_at);

            Livewire::actingAs($owner)->test(SubscriptionPortal::class)
                ->assertSee('Complimentary Access')
                ->assertSee('request a no-charge extension')
                ->assertDontSee('Request a renewal (CASH)')
                ->assertDontSee('Submit CASH Renewal Request');
        }
        $this->assertSame(0, SubscriptionPayment::query()->where('status', 'PENDING')->count());
    }

    public function test_paid_mode_preserves_cash_renewal_messages_and_portal(): void
    {
        config(['platform.billing_enabled' => true, 'mail.default' => 'array', 'services.sms.driver' => 'null']);
        foreach ([1 => 'SUBSCRIPTION_GRACE_PERIOD', 4 => 'SUBSCRIPTION_EXPIRED'] as $days => $type) {
            $tenant = $this->tenant();
            $tenant->update(['subscription_expires_at' => now()->subDays($days)]);
            $owner = $this->owner($tenant);
            $owner->update(['email_notifications_enabled' => false, 'sms_notifications_enabled' => false]);
            app(SubscriptionService::class)->checkAndExpireSubscriptions();
            $notice = Notification::query()->where('user_id', $owner->id)->where('type', $type)->sole();
            $this->assertStringContainsString('renew', strtolower($notice->message));
            $this->assertStringNotContainsString('no-charge extension', $notice->message);
            Livewire::actingAs($owner)->test(SubscriptionPortal::class)
                ->assertSee('Request a renewal (CASH)')
                ->assertSee('Submit CASH Renewal Request')
                ->assertDontSee('request a no-charge extension');
        }
    }

    public function test_renewal_is_blocked_when_billing_disabled(): void
    {
        config(['platform.billing_enabled' => false]);
        $tenant = $this->tenant();
        $owner = $this->owner($tenant);
        $plan = SubscriptionPlan::query()->where('slug', 'starter')->firstOrFail();

        Livewire::actingAs($owner)
            ->test(SubscriptionPortal::class)
            ->set('selectedPlanId', $plan->id)
            ->set('billingCycle', 'MONTHLY')
            ->call('requestRenewal')
            ->assertSet('errorMessage', fn ($value) => is_string($value) && str_contains($value, 'billing is disabled'));

        $this->assertSame(0, SubscriptionPayment::query()->where('tenant_id', $tenant->id)->count());
    }

    public function test_renewal_creates_pending_cash_payment_with_exact_plan_price(): void
    {
        config(['platform.billing_enabled' => true]);
        $tenant = $this->tenant();
        $owner = $this->owner($tenant);
        $plan = SubscriptionPlan::query()->where('slug', 'starter')->firstOrFail();

        Livewire::actingAs($owner)
            ->test(SubscriptionPortal::class)
            ->set('selectedPlanId', $plan->id)
            ->set('billingCycle', 'MONTHLY')
            ->set('transactionReference', 'PORTAL-RCP-1')
            ->call('requestRenewal')
            ->assertSet('errorMessage', null);

        $payment = SubscriptionPayment::query()->where('tenant_id', $tenant->id)->firstOrFail();
        $this->assertSame('PENDING', $payment->status);
        $this->assertSame('CASH', $payment->payment_method);
        $this->assertEqualsWithDelta((float) $plan->price_monthly, (float) $payment->amount, 0.01);
        // Pending payment must never activate the tenant.
        $this->assertSame($tenant->subscription_expires_at->toDateString(), $tenant->fresh()->subscription_expires_at->toDateString());
    }

    public function test_cancellation_at_period_end_and_resume(): void
    {
        config(['platform.billing_enabled' => true]);
        $tenant = $this->tenant();
        $owner = $this->owner($tenant);

        Livewire::actingAs($owner)
            ->test(SubscriptionPortal::class)
            ->call('requestCancellation');

        $this->assertTrue((bool) $tenant->fresh()->cancel_at_period_end);
        $this->assertNotNull($tenant->fresh()->cancellation_requested_at);
        // Access is not cut early.
        $this->assertSame('ACTIVE', $tenant->fresh()->subscription_status);

        Livewire::actingAs($owner)
            ->test(SubscriptionPortal::class)
            ->call('resumeSubscription');

        $this->assertFalse((bool) $tenant->fresh()->cancel_at_period_end);
        $this->assertNull($tenant->fresh()->cancellation_requested_at);
    }

    public function test_non_owner_tenant_staff_and_customers_are_forbidden(): void
    {
        $tenant = $this->tenant();
        $staff = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'ROLE_FLOOR_STAFF',
            'status' => 'ACTIVE',
        ]);
        $customer = User::factory()->create(['role' => 'ROLE_CUSTOMER', 'status' => 'ACTIVE', 'tenant_id' => null]);

        Livewire::actingAs($staff)->test(SubscriptionPortal::class)->assertStatus(403);
        Livewire::actingAs($customer)->test(SubscriptionPortal::class)->assertStatus(403);
    }
}
