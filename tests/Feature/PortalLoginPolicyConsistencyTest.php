<?php

namespace Tests\Feature;

use App\Livewire\Auth\Login;
use App\Livewire\CustomerLogin;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Auth\Events\Login as LoginEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PortalLoginPolicyConsistencyTest extends TestCase
{
    use RefreshDatabase;

    public static function entrypoints(): array
    {
        return [
            'general Livewire' => [Login::class],
            'customer Livewire' => [CustomerLogin::class],
            'general native POST' => ['/login'],
            'customer native POST' => ['/customer/login'],
        ];
    }

    private function signIn(string $entrypoint, User $user, bool $allowed): void
    {
        $credentials = ['email' => $user->email, 'password' => 'password'];
        Event::fake([LoginEvent::class]);
        session(['synthetic_portal_state' => 'stale']);
        if (str_starts_with($entrypoint, '/')) {
            $response = $this->from($entrypoint)->post($entrypoint, $credentials);
            if ($allowed) {
                $response->assertRedirect(route($user->portalHomeRoute()));
            } else {
                $response->assertSessionHasErrors('email');
            }
        } else {
            $component = Livewire::test($entrypoint)
                ->set('email', $credentials['email'])
                ->set('password', $credentials['password'])
                ->call('login');
            if ($allowed) {
                $component->assertRedirect(route($user->portalHomeRoute()));
            } else {
                $component->assertHasErrors('email');
            }
        }

        if ($allowed) {
            $this->assertAuthenticatedAs($user);
            $this->assertNotNull($user->fresh()->last_login_at);
        } else {
            $this->assertGuest();
            $this->assertNull($user->fresh()->last_login_at);
            Event::assertNotDispatched(LoginEvent::class);
            $this->assertFalse(session()->has('synthetic_portal_state'));
        }
    }

    #[DataProvider('entrypoints')]
    public function test_pending_account_is_rejected_at_sign_in(string $entrypoint): void
    {
        $user = User::factory()->create(['role' => 'ROLE_CUSTOMER', 'status' => 'PENDING']);
        $this->signIn($entrypoint, $user, false);
    }

    #[DataProvider('entrypoints')]
    public function test_unknown_account_state_is_rejected_at_sign_in(string $entrypoint): void
    {
        $user = User::factory()->create(['role' => 'ROLE_CUSTOMER', 'status' => 'REVIEW']);
        $this->signIn($entrypoint, $user, false);
    }

    #[DataProvider('entrypoints')]
    public function test_suspended_account_is_rejected_at_sign_in(string $entrypoint): void
    {
        $user = User::factory()->create(['role' => 'ROLE_CUSTOMER', 'status' => 'SUSPENDED']);
        $this->signIn($entrypoint, $user, false);
    }

    #[DataProvider('entrypoints')]
    public function test_locked_vendor_is_rejected_at_sign_in(string $entrypoint): void
    {
        $tenant = Tenant::create([
            'name' => 'Synthetic Locked Vendor',
            'slug' => 'synthetic-locked-vendor',
            'email' => 'locked-vendor@example.test',
            'phone' => '00000000000',
            'address' => 'Synthetic test',
            'verification_status' => 'SUSPENDED',
        ]);
        $user = User::factory()->create(['role' => 'ROLE_TENANT_OWNER', 'tenant_id' => $tenant->id]);
        $this->signIn($entrypoint, $user, false);
    }

    #[DataProvider('entrypoints')]
    public function test_active_customer_without_tenant_uses_customer_portal(string $entrypoint): void
    {
        $user = User::factory()->create(['role' => 'ROLE_CUSTOMER', 'tenant_id' => null]);
        $this->assertSame('customer.dashboard', $user->portalHomeRoute());
        $this->signIn($entrypoint, $user, true);
    }

    #[DataProvider('entrypoints')]
    public function test_active_platform_admin_uses_admin_portal(string $entrypoint): void
    {
        $user = User::factory()->create(['role' => 'ROLE_SUPER_ADMIN', 'tenant_id' => null]);
        $this->assertSame('admin.dashboard', $user->portalHomeRoute());
        $this->signIn($entrypoint, $user, true);
    }

    #[DataProvider('entrypoints')]
    public function test_active_vendor_uses_vendor_portal(string $entrypoint): void
    {
        $tenant = Tenant::create([
            'name' => 'Synthetic Active Vendor',
            'slug' => 'synthetic-active-vendor',
            'email' => 'active-vendor@example.test',
            'phone' => '00000000000',
            'address' => 'Synthetic test',
            'verification_status' => 'APPROVED',
            'subscription_status' => 'ACTIVE',
            'subscription_expires_at' => now()->addMonth(),
            'is_active' => true,
        ]);
        $user = User::factory()->create(['role' => 'ROLE_TENANT_OWNER', 'tenant_id' => $tenant->id]);
        $this->assertSame('dashboard', $user->portalHomeRoute());
        $this->signIn($entrypoint, $user, true);
    }

    #[DataProvider('entrypoints')]
    public function test_wrong_password_keeps_generic_rejection(string $entrypoint): void
    {
        $user = User::factory()->create(['role' => 'ROLE_CUSTOMER', 'status' => 'PENDING']);
        $credentials = ['email' => $user->email, 'password' => 'synthetic-wrong-password'];
        $message = 'These credentials do not match our registered records.';
        if (str_starts_with($entrypoint, '/')) {
            $this->from($entrypoint)->post($entrypoint, $credentials)
                ->assertSessionHasErrors(['email' => $message]);
        } else {
            Livewire::test($entrypoint)
                ->set('email', $credentials['email'])
                ->set('password', $credentials['password'])
                ->call('login')
                ->assertHasErrors('email')
                ->assertSee($message);
        }
        $this->assertGuest();
        $this->assertNull($user->fresh()->last_login_at);
    }
}
