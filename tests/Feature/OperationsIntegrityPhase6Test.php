<?php

namespace Tests\Feature;

use App\Livewire\InventoryTracker;
use App\Livewire\PackageManager;
use App\Models\Booking;
use App\Models\Hall;
use App\Models\InventoryItem;
use App\Models\Package;
use App\Models\StaffPayroll;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 6 — Packages, inventory & operations.
 *
 * Package lifecycle guards, inventory archive/restore rules, payroll maths.
 */
class OperationsIntegrityPhase6Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function owner(): User
    {
        $hall = Hall::query()->firstOrFail();

        $owner = User::factory()->create([
            'tenant_id' => $hall->tenant_id,
            'role' => 'ROLE_TENANT_OWNER',
            'status' => 'ACTIVE',
        ]);

        $owner->assignRole('ROLE_TENANT_OWNER');

        return $owner->fresh();
    }

    /* -------------------------------------------------------------- packages */

    public function test_owner_can_create_a_package_with_menu_items(): void
    {
        $owner = $this->owner();

        Livewire::actingAs($owner)
            ->test(PackageManager::class)
            ->set('packageName', 'Royal Feast Phase Six')
            ->set('perHeadPrice', 2500)
            ->set('minGuests', 150)
            ->set('menuItems', ['Chicken Biryani', 'Mutton Qorma'])
            ->call('savePackage')
            ->assertHasNoErrors();

        $package = Package::query()->where('name', 'Royal Feast Phase Six')->firstOrFail();

        $this->assertSame(2500.0, (float) $package->per_head_price);
        $this->assertSame(['Chicken Biryani', 'Mutton Qorma'], $package->menu_items_json);
        $this->assertSame($owner->tenant_id, $package->tenant_id);
    }

    public function test_package_attached_to_an_active_booking_cannot_be_deleted(): void
    {
        $owner = $this->owner();
        $hall = Hall::query()->firstOrFail();

        $package = Package::create([
            'tenant_id' => $owner->tenant_id,
            'name' => 'Attached Package',
            'per_head_price' => 2000,
            'min_guests' => 100,
            'menu_items_json' => ['Rice'],
            'is_active' => true,
        ]);

        Booking::create([
            'tenant_id' => $owner->tenant_id,
            'hall_id' => $hall->id,
            'package_id' => $package->id,
            'booking_reference' => 'BK-'.strtoupper(substr(bin2hex(random_bytes(3)), 0, 6)),
            'customer_name' => 'Package Client',
            'customer_phone' => '+92 300 7654321',
            'event_type' => 'Barat',
            'event_date' => now()->addDays(210)->toDateString(),
            'slot_type' => 'EVENING',
            'guest_count' => 200,
            'grand_total' => 400000,
            'advance_paid' => 0,
            'balance_due' => 400000,
            'status' => 'CONFIRMED',
        ]);

        Livewire::actingAs($owner)
            ->test(PackageManager::class)
            ->call('deletePackage', $package->id)
            ->assertSet('errorMessage', fn ($message) => str_contains((string) $message, 'active booking'));

        $this->assertDatabaseHas('packages', ['id' => $package->id]);
    }

    public function test_platform_admin_without_tenant_selection_cannot_mutate_packages(): void
    {
        $admin = User::factory()->create([
            'tenant_id' => null,
            'role' => 'ROLE_SUPER_ADMIN',
            'status' => 'ACTIVE',
        ]);

        $admin->assignRole('ROLE_SUPER_ADMIN');

        Livewire::actingAs($admin->fresh())
            ->test(PackageManager::class)
            ->set('packageName', 'Should Never Persist')
            ->set('perHeadPrice', 2500)
            ->set('minGuests', 100)
            ->set('menuItems', ['Rice'])
            ->call('savePackage');

        $this->assertDatabaseMissing('packages', ['name' => 'Should Never Persist']);
    }

    /* ------------------------------------------------------------- inventory */

    public function test_inventory_item_with_remaining_stock_cannot_be_archived(): void
    {
        $owner = $this->owner();

        $item = InventoryItem::create([
            'tenant_id' => $owner->tenant_id,
            'name' => 'Basmati Rice Phase Six',
            'unit' => 'KG',
            'current_stock' => 25,
            'is_active' => true,
        ]);

        Livewire::actingAs($owner)
            ->test(InventoryTracker::class)
            ->call('deleteItem', $item->id);

        // The archive must be refused while stock remains.
        $this->assertTrue((bool) $item->fresh()->is_active);
        $this->assertSame(25.0, (float) $item->fresh()->current_stock);
    }

    public function test_zero_stock_item_can_be_archived_and_restored(): void
    {
        $owner = $this->owner();

        $item = InventoryItem::create([
            'tenant_id' => $owner->tenant_id,
            'name' => 'Empty Item Phase Six',
            'unit' => 'KG',
            'current_stock' => 0,
            'is_active' => true,
        ]);

        Livewire::actingAs($owner)
            ->test(InventoryTracker::class)
            ->call('deleteItem', $item->id)
            ->assertHasNoErrors();

        $this->assertFalse((bool) $item->fresh()->is_active);

        Livewire::actingAs($owner)
            ->test(InventoryTracker::class)
            ->call('restoreItem', $item->id)
            ->assertHasNoErrors();

        $this->assertTrue((bool) $item->fresh()->is_active);
    }

    /* --------------------------------------------------------------- payroll */

    public function test_payroll_net_calculation_uses_paisa_precision(): void
    {
        // 10000.10 + (2h * 500.50) + 1000.25 - 250.75 = 11750.60
        $net = StaffPayroll::calculateNet(10000.10, 2, 500.50, 1000.25, 250.75);

        $this->assertSame(11750.60, round($net, 2));
    }

    public function test_payroll_net_rejects_negative_or_non_finite_values(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        StaffPayroll::calculateNet(10000, 0, 0, -1, 0);
    }

    public function test_payroll_net_is_never_negative(): void
    {
        $net = StaffPayroll::calculateNet(1000, 0, 0, 0, 5000);

        $this->assertSame(0.0, round($net, 2));
    }
}
