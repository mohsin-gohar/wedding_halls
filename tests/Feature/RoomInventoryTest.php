<?php

namespace Tests\Feature;

use App\Livewire\VendorRoomInventory;
use App\Models\RoomInventory;
use App\Models\ServiceBooking;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VendorCategory;
use App\Models\VendorLocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RoomInventoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_manage_and_archive_rooms_without_deleting_them(): void
    {
        $owner = $this->userFor($this->tenant('first'));
        $component = Livewire::actingAs($owner)->test(VendorRoomInventory::class)
            ->assertSee('No active rooms')
            ->set('property_name', '  Pearl Suites  ')
            ->set('room_number', '204-A')
            ->set('room_type', 'Suite')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Pearl Suites · 204-A');

        $room = RoomInventory::sole();
        $this->assertSame($owner->tenant_id, $room->tenant_id);

        $component->set('property_name', 'pearl suites')
            ->set('room_number', '204-a')
            ->call('save')
            ->assertHasErrors('room_number');

        $component->call('edit', $room->id)->set('room_type', 'Family suite')
            ->call('save')->assertHasNoErrors()->assertSee('Family suite')
            ->call('archive', $room->id)->assertDontSee('Pearl Suites · 204-A')
            ->set('showArchived', true)->assertSee('Pearl Suites · 204-A')
            ->call('restore', $room->id)->set('showArchived', false)
            ->assertSee('Pearl Suites · 204-A');

        $this->assertSame($room->id, RoomInventory::sole()->id);
        $this->assertNull($room->fresh()->archived_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'ROOM_INVENTORY_ARCHIVED', 'tenant_id' => $owner->tenant_id, 'entity_id' => (string) $room->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'ROOM_INVENTORY_RESTORED', 'tenant_id' => $owner->tenant_id, 'entity_id' => (string) $room->id]);
    }

    public function test_confirmed_booking_stays_cannot_overlap_but_can_share_checkout_boundary(): void
    {
        $tenant = $this->tenant('second');
        $owner = $this->userFor($tenant);
        $left = $this->booking($tenant, 'TEST-STAY-1');
        $right = $this->booking($tenant, 'TEST-STAY-2');

        $component = Livewire::actingAs($owner)->test(VendorRoomInventory::class)
            ->set('property_name', 'Private Property')->set('room_number', '02')
            ->call('save');

        $room = RoomInventory::sole();
        $in = today()->addDays(3);
        $boundary = today()->addDays(5);
        $out = today()->addDays(7);

        $component->call('openStays', $room->id)
            ->set('booking_reference', $left->booking_reference)
            ->set('check_in', $in->toDateString())
            ->set('check_out', $boundary->toDateString())
            ->call('assignStay')->assertHasNoErrors()
            ->assertSee('TEST-STAY-1');

        $stay = $room->stays()->sole();

        $component->set('booking_reference', $right->booking_reference)
            ->set('check_in', $in->toDateString())
            ->set('check_out', $out->toDateString())
            ->call('assignStay')->assertHasErrors('check_in')
            ->set('check_in', $boundary->toDateString())
            ->call('assignStay')->assertHasNoErrors()->assertSee('TEST-STAY-2')
            ->call('releaseStay', $stay->id)->assertHasNoErrors()
            ->call('archive', $room->id);

        $this->assertNotNull($stay->fresh()->released_at);
        $this->assertCount(2, $room->stays);
        $this->assertNotNull($room->fresh()->archived_at);
        $this->assertSame('CONFIRMED', $left->fresh()->status);
        $this->assertSame('02', $stay->fresh()->room_number);
        $this->assertDatabaseHas('audit_logs', ['action' => 'ROOM_STAY_RELEASED', 'tenant_id' => $owner->tenant_id, 'entity_id' => (string) $stay->id]);
    }

    public function test_stay_rejects_other_tenants_bookings_and_inventory_is_tenant_scoped(): void
    {
        $mine = $this->tenant('mine');
        $other = $this->tenant('other');
        $otherBooking = $this->booking($other, 'TEST-OTHER-TENANT');
        $owner = $this->userFor($mine);

        $otherRoom = new RoomInventory([
            'property_name' => 'Other hotel', 'property_key' => 'other hotel',
            'room_number' => '03', 'room_key' => '03',
        ]);
        $otherRoom->tenant_id = $other->id;
        $otherRoom->save();

        $test = Livewire::actingAs($owner)->test(VendorRoomInventory::class);
        $test->assertDontSee('Other hotel')
            ->set('search', '%')
            ->assertDontSee('Other hotel')
            ->call('archive', $otherRoom->id)->assertNotFound();
        $this->assertNull($otherRoom->fresh()->archived_at);

        $component = Livewire::actingAs($owner)->test(VendorRoomInventory::class)
            ->set('property_name', 'My hotel')->set('room_number', '03')->call('save');
        $room = RoomInventory::query()->where('tenant_id', $mine->id)->sole();

        $component->call('openStays', $room->id)
            ->set('booking_reference', $otherBooking->booking_reference)
            ->set('check_in', '2026-12-29')->set('check_out', '2026-12-30')
            ->call('assignStay')->assertHasErrors('booking_reference');
        $this->assertDatabaseCount('room_stays', 0);
    }

    public function test_view_only_role_cannot_mutate_and_wrong_category_or_locked_tenant_cannot_view(): void
    {
        $tenant = $this->tenant('view');
        $staff = $this->userFor($tenant, 'ROLE_SERVICE_STAFF');

        Livewire::actingAs($staff)->test(VendorRoomInventory::class)
            ->assertSee('Room inventory')->assertDontSee('Add a room')
            ->set('property_name', 'Denied')->set('room_number', '01')
            ->call('save')->assertForbidden();

        $otherCategory = VendorCategory::create(['name' => 'Transport', 'slug' => 'transport', 'booking_mode' => 'REQUEST_QUOTE']);
        $other = $this->tenant('wrong-category');
        $other->update(['vendor_category_id' => $otherCategory->id]);

        Livewire::actingAs($this->userFor($other))->test(VendorRoomInventory::class)->assertForbidden();

        $branch = VendorLocation::create(['tenant_id' => $tenant->id, 'name' => 'North', 'slug' => 'north', 'city' => 'Karachi', 'address' => 'Test branch']);
        $staff->update(['vendor_location_id' => $branch->id]);
        Livewire::actingAs($staff->fresh())->test(VendorRoomInventory::class)->assertForbidden();

        $tenant->update(['subscription_status' => 'EXPIRED']);
        Livewire::actingAs($this->userFor($tenant))->test(VendorRoomInventory::class)->assertForbidden();
        $this->assertDatabaseCount('room_inventories', 0);
    }

    private function tenant(string $suffix): Tenant
    {
        $category = VendorCategory::firstOrCreate(['slug' => 'travel-hospitality'], [
            'name' => 'Travel and hospitality',
            'booking_mode' => 'REQUEST_QUOTE',
        ]);

        return Tenant::create([
            'name' => 'Hospitality '.$suffix,
            'slug' => 'hospitality-'.$suffix,
            'business_type' => 'vendor',
            'vendor_category_id' => $category->id,
            'is_active' => true,
            'subscription_status' => 'ACTIVE',
        ]);
    }

    private function userFor(Tenant $tenant, string $role = 'ROLE_TENANT_OWNER'): User
    {
        return User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => $role,
            'status' => 'ACTIVE',
        ]);
    }

    private function booking(Tenant $tenant, string $reference): ServiceBooking
    {
        return ServiceBooking::create([
            'tenant_id' => $tenant->id,
            'customer_id' => User::factory()->create(['role' => 'ROLE_CUSTOMER'])->id,
            'booking_reference' => $reference,
            'event_name' => 'Room inventory synthetic test',
            'event_date' => today()->addDays(3)->toDateString(),
            'status' => 'CONFIRMED',
        ]);
    }
}
