<?php

namespace Tests\Feature;

use App\Livewire\AdminDashboard;
use App\Models\SubscriptionPayment;
use App\Models\Tenant;
use App\Models\User;
use App\Services\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ComplimentaryOnboardingPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_provisioning_uses_the_same_complimentary_window_as_registration(): void
    {
        $this->seed();
        $days = (int) config('platform.free_access_days', 30);
        $admin = User::where('role', 'ROLE_SUPER_ADMIN')->firstOrFail();

        Livewire::actingAs($admin)
            ->test(AdminDashboard::class)
            ->set('newBusinessName', 'Onboarding Policy Venue')
            ->set('newCity', 'Lahore')
            ->set('newMinCapacity', 50)
            ->set('newMaxCapacity', 500)
            ->set('newBaseRent', 100000)
            ->set('newOwnerName', 'Policy Owner')
            ->set('newOwnerEmail', 'policy-owner@example.test')
            ->set('newOwnerPassword', 'secure-password-123')
            ->set('newOwnerPhone', '03001234567')
            ->call('provisionHallAccount')
            ->assertHasNoErrors();

        $tenant = Tenant::query()->where('slug', 'onboarding-policy-venue')->firstOrFail();
        $this->assertSame('ACTIVE', $tenant->subscription_status);
        $expected = now()->addDays($days)->toDateString();
        $this->assertSame($expected, $tenant->subscription_expires_at->toDateString());
    }

    public function test_super_admin_grants_one_free_extension_without_payment_or_unsuspension(): void
    {
        config(['platform.billing_enabled' => false, 'platform.free_access_days' => 30]);
        $this->seed();
        $admin = User::where('role', 'ROLE_SUPER_ADMIN')->firstOrFail();
        $tenant = Tenant::query()->firstOrFail();
        $tenant->update([
            'is_active' => true,
            'verification_status' => 'APPROVED',
            'subscription_status' => 'EXPIRED',
            'subscription_expires_at' => now()->subDays(4),
            'cancel_at_period_end' => false,
            'cancellation_requested_at' => null,
        ]);
        $payments = SubscriptionPayment::count();
        $this->assertTrue($tenant->fresh()->isLocked());

        $page = Livewire::actingAs($admin)->test(AdminDashboard::class)
            ->call('openEditVendorModal', (string) $tenant->id)
            ->call('extendComplimentaryAccess')
            ->assertHasNoErrors();

        $fresh = $tenant->fresh();
        $this->assertSame('ACTIVE', $fresh->subscription_status);
        $this->assertSame(now()->addDays(30)->toDateString(), $fresh->subscription_expires_at->toDateString());
        $this->assertTrue($fresh->canAcceptBookings());
        $this->assertSame($payments, SubscriptionPayment::count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'COMPLIMENTARY_ACCESS_EXTENDED', 'entity_id' => (string) $tenant->id]);

        $expiry = $fresh->subscription_expires_at->toDateTimeString();
        $service = app(SubscriptionService::class);
        $this->assertFalse($service->grantComplimentaryExtension((string) $tenant->id, $admin));
        $this->assertSame($expiry, $tenant->fresh()->subscription_expires_at->toDateTimeString());

        $tenant->update(['subscription_status' => 'SUSPENDED', 'subscription_expires_at' => now()->subDays(4)]);
        $this->assertFalse($service->grantComplimentaryExtension((string) $tenant->id, $admin));
        $this->assertTrue($tenant->fresh()->isLocked());

        $tenant->update(['subscription_status' => 'EXPIRED', 'verification_status' => 'APPROVED', 'cancel_at_period_end' => true]);
        $this->assertFalse($service->grantComplimentaryExtension((string) $tenant->id, $admin));
        $tenant->update(['cancel_at_period_end' => false]);
        config(['platform.billing_enabled' => true]);
        $this->assertFalse($service->grantComplimentaryExtension((string) $tenant->id, $admin));
    }
}
