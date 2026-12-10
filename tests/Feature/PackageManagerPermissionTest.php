<?php

namespace Tests\Feature;

use App\Livewire\PackageManager;
use App\Models\Hall;
use App\Models\Package;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PackageManagerPermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_manager_can_view_packages_but_cannot_mutate_them(): void
    {
        $hall = Hall::query()->firstOrFail();
        $manager = User::factory()->create([
            'tenant_id' => $hall->tenant_id,
            'role' => 'ROLE_MANAGER',
            'status' => 'ACTIVE',
        ]);

        Livewire::actingAs($manager)
            ->test(PackageManager::class)
            ->assertOk()
            ->call('openCreateModal')
            ->assertForbidden();

        Livewire::actingAs($manager)
            ->test(PackageManager::class)
            ->set('menuItems', ['Chicken Biryani'])
            ->call('removeMenuItem', 0)
            ->assertForbidden();
    }

    public function test_platform_admin_must_select_a_tenant_before_create_actions_are_offered(): void
    {
        $admin = User::query()->where('email', 'admin@riwajgrand.com')->firstOrFail();
        $tenant = Tenant::query()->where('slug', 'riwaj-grand')->firstOrFail();

        $component = Livewire::actingAs($admin)
            ->test(PackageManager::class)
            ->assertOk()
            ->assertDontSee('+ New Catering Package')
            ->assertDontSee('+ Add Package')
            ->assertSee('Select a venue above to load and manage its catering packages.');

        $component->call('selectTenant', (string) $tenant->id)
            ->assertSee('+ New Catering Package')
            ->assertSee('+ Add Package')
            ->assertDontSee('Select a venue above to load and manage its catering packages.');
    }

    public function test_edit_modal_flattens_grouped_seeded_menu_items(): void
    {
        $hall = Hall::query()->firstOrFail();
        $owner = User::query()
            ->where('tenant_id', $hall->tenant_id)
            ->where('role', 'ROLE_TENANT_OWNER')
            ->firstOrFail();

        $package = Package::query()
            ->where('tenant_id', $hall->tenant_id)
            ->whereNotNull('menu_items_json')
            ->firstOrFail();

        // The production seed stores menu_items_json as category => [dishes].
        // Opening the edit modal must not pass those arrays to Blade as strings.
        $this->assertTrue(collect($package->menu_items_json)->contains(fn ($value) => is_array($value)));

        $component = Livewire::actingAs($owner)
            ->test(PackageManager::class)
            ->call('openEditModal', (string) $package->id)
            ->assertOk()
            ->assertSet('showPackageModal', true)
            ->assertSee('Mutton Qorma Mughlai');

        $menuItems = $component->get('menuItems');

        $this->assertNotEmpty($menuItems);
        $this->assertSame($package->flatMenuItems(), $menuItems);
        $this->assertSame(array_values(array_unique($menuItems)), $menuItems);

        foreach ($menuItems as $item) {
            $this->assertIsString($item);
        }
    }

    public function test_package_price_cannot_overflow_decimal_storage(): void
    {
        $hall = Hall::query()->firstOrFail();
        $owner = User::query()
            ->where('tenant_id', $hall->tenant_id)
            ->where('role', 'ROLE_TENANT_OWNER')
            ->firstOrFail();

        Livewire::actingAs($owner)
            ->test(PackageManager::class)
            ->set('packageName', 'Overflow Catering Package')
            ->set('perHeadPrice', 100_000_000)
            ->set('minGuests', 50)
            ->set('menuItems', ['Chicken Biryani'])
            ->call('savePackage')
            ->assertHasErrors(['perHeadPrice']);

        $this->assertDatabaseMissing('packages', [
            'tenant_id' => $owner->tenant_id,
            'name' => 'Overflow Catering Package',
        ]);
    }
}
