<?php

namespace Tests\Feature;

use App\Livewire\Auth\Register;
use App\Livewire\CustomerRegister;
use App\Models\User;
use App\Models\VendorCategory;
use App\Support\PermissionMatrix;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PermissionCatalogProvisioningTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_only_database_has_a_read_only_catalog_gate_and_can_provision_without_reassigning_users(): void
    {
        $this->assertSame(0, Role::count());
        $this->artisan('rbac:catalog')->assertExitCode(1);
        $this->assertSame(0, Role::count());
        $this->assertSame(0, Permission::count());

        $custom = Role::findOrCreate('PRIVATE_CUSTOM_ROLE', 'web');
        $permission = Permission::findOrCreate('private.custom', 'web');
        $custom->givePermissionTo($permission);
        $legacy = User::factory()->create(['role' => 'ROLE_CUSTOMER']);
        $legacy->assignRole($custom);
        $before = DB::table('model_has_roles')->count();

        $this->artisan('rbac:catalog', ['--apply' => true])->assertExitCode(0);
        $this->artisan('rbac:catalog')->assertExitCode(0);
        $this->artisan('rbac:catalog', ['--apply' => true])->assertExitCode(0);

        $this->assertSame($before, DB::table('model_has_roles')->count());
        $this->assertTrue($legacy->fresh()->hasRole('PRIVATE_CUSTOM_ROLE'));
        $this->assertFalse($legacy->fresh()->hasRole('ROLE_CUSTOMER'));
        $this->assertTrue($custom->fresh()->hasPermissionTo('private.custom'));

        foreach (PermissionMatrix::allRoles() as $name) {
            $this->assertEqualsCanonicalizing(PermissionMatrix::permissionsForRole($name), Role::findByName($name, 'web')->permissions()->pluck('name')->all());
        }

        $this->assertSame(0, Role::findByName('ROLE_CUSTOMER', 'web')->permissions()->count());
    }

    public function test_existing_grant_drift_fails_closed_without_modifying_roles_or_assignments(): void
    {
        $customer = Role::findOrCreate('ROLE_CUSTOMER', 'web');
        $overgrant = Permission::findOrCreate('qa.unexpected', 'web');
        $customer->givePermissionTo($overgrant);

        $this->artisan('rbac:catalog', ['--apply' => true])->assertExitCode(1);
        $this->assertSame(1, Role::count());
        $this->assertSame(1, Permission::count());
        $this->assertTrue($customer->fresh()->hasPermissionTo('qa.unexpected'));
        $this->assertSame(0, DB::table('model_has_roles')->count());
    }

    public function test_missing_roles_refuse_both_signups_cleanly_without_partial_records(): void
    {
        config(['services.turnstile.enabled' => false, 'platform.vendor_registration_open' => true]);

        Livewire::test(CustomerRegister::class)
            ->set('name', 'Synthetic Customer')
            ->set('email', 'missing-role-customer@example.test')
            ->set('phone', '0000000000')
            ->set('password', 'Synthetic-only-strong-pass-123')
            ->set('password_confirmation', 'Synthetic-only-strong-pass-123')
            ->call('register')
            ->assertHasErrors('email');

        $this->assertDatabaseMissing('users', ['email' => 'missing-role-customer@example.test']);
        $this->assertGuest();

        $category = VendorCategory::create([
            'name' => 'Synthetic Photography',
            'slug' => 'photography',
            'booking_mode' => 'HOURLY',
            'is_active' => true,
        ]);

        Livewire::test(Register::class)
            ->set('hallName', 'Synthetic Vendor')
            ->set('ownerName', 'Synthetic Owner')
            ->set('email', 'missing-role-vendor@example.test')
            ->set('phone', '0000000000')
            ->set('city', 'Lahore')
            ->set('country', 'PK')
            ->set('vendorCategoryId', $category->id)
            ->set('password', 'Synthetic-only-strong-pass-456')
            ->set('password_confirmation', 'Synthetic-only-strong-pass-456')
            ->call('register')
            ->assertHasErrors('email');

        $this->assertDatabaseMissing('users', ['email' => 'missing-role-vendor@example.test']);
        $this->assertDatabaseMissing('tenants', ['email' => 'missing-role-vendor@example.test']);
        $this->assertGuest();
    }

    public function test_both_public_signup_paths_work_after_catalog_only_provisioning(): void
    {
        config(['services.turnstile.enabled' => false, 'platform.vendor_registration_open' => true]);
        $this->assertSame(0, Role::count());
        $this->artisan('rbac:catalog', ['--apply' => true])->assertExitCode(0);

        Livewire::test(CustomerRegister::class)
            ->set('name', 'Synthetic Customer')
            ->set('email', 'signup-customer@example.test')
            ->set('phone', '0000000000')
            ->set('password', 'Synthetic-only-strong-pass-123')
            ->set('password_confirmation', 'Synthetic-only-strong-pass-123')
            ->call('register')
            ->assertHasNoErrors()
            ->assertRedirect(route('customer.dashboard'));

        $customer = User::where('email', 'signup-customer@example.test')->sole();
        $this->assertTrue($customer->hasRole('ROLE_CUSTOMER'));
        $this->assertNull($customer->tenant_id);
        $this->assertFalse($customer->isSuperAdmin());
        auth()->logout();

        $category = VendorCategory::create([
            'name' => 'Synthetic Photography',
            'slug' => 'photography',
            'booking_mode' => 'HOURLY',
            'is_active' => true,
        ]);

        Livewire::test(Register::class)
            ->set('hallName', 'Synthetic Vendor')
            ->set('ownerName', 'Synthetic Owner')
            ->set('email', 'signup-vendor@example.test')
            ->set('phone', '0000000000')
            ->set('city', 'Lahore')
            ->set('country', 'PK')
            ->set('vendorCategoryId', $category->id)
            ->set('password', 'Synthetic-only-strong-pass-456')
            ->set('password_confirmation', 'Synthetic-only-strong-pass-456')
            ->call('register')
            ->assertHasNoErrors()
            ->assertRedirect(route('vendor.dashboard.photography'));

        $owner = User::where('email', 'signup-vendor@example.test')->sole();
        $this->assertTrue($owner->hasRole('ROLE_TENANT_OWNER'));
        $this->assertNotNull($owner->tenant_id);
        $this->assertFalse($owner->isSuperAdmin());
        $this->assertSame('PENDING', $owner->tenant->verification_status);
    }
}
