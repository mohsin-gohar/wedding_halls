<?php

namespace Tests\Feature;

use App\Livewire\VendorFleetRoster;
use App\Models\CarFleet;
use App\Models\FleetDispatch;
use App\Models\FleetDriver;
use App\Models\FleetMaintenanceWindow;
use App\Models\ServiceBooking;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VendorCategory;
use App\Services\FleetRosterService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class FleetRosterTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_use_roster_to_create_vehicle_driver_and_dispatch(): void
    {
        $this->withoutVite();
        $actor = $this->actor();
        $booking = $this->booking($actor);
        $board = Livewire::actingAs($actor)->test(VendorFleetRoster::class)
            ->assertSee('Fleet & driver roster')
            ->set('vehicle', $this->vehicleData('FLEET 101'))
            ->call('saveVehicle')->assertHasNoErrors()->assertSee('Vehicle saved.')
            ->set('driver', ['name' => 'Test Driver', 'phone' => '+92 300 1234567'])
            ->call('saveDriver')->assertHasNoErrors()->assertSee('Driver saved.');
        $vehicle = CarFleet::firstOrFail();
        $driver = FleetDriver::firstOrFail();
        $data = $this->dispatchData($booking, $vehicle->id, $driver->id);
        $board->set('dispatchForm', $data)->call('scheduleDispatch')->assertHasNoErrors()->assertSee('Dispatch scheduled.');
        $dispatch = FleetDispatch::firstOrFail();
        $this->assertSame($actor->tenant_id, $dispatch->tenant_id);
        $this->assertSame($booking->id, $dispatch->service_booking_id);
        $this->assertSame($booking->booking_reference, $dispatch->booking_reference);
        $this->assertStringContainsString('FLEET 101', $dispatch->vehicle_label);
        $this->assertSame('Test Driver', $dispatch->driver_name);
        $this->assertSame(CarbonImmutable::parse($data['startsAt'], 'Asia/Karachi')->utc()->toDateTimeString(), $dispatch->starts_at);

        $board->call('setArchived', 'vehicle', $vehicle->id, true)->assertHasErrors('asset');
        $board->call('cancelDispatch', $dispatch->id)->assertSee('Dispatch cancelled.');
        $board->call('setArchived', 'vehicle', $vehicle->id, true)->assertHasNoErrors();
        $board->assertDontSee('8 passengers');
        $this->assertNotNull($vehicle->fresh()->archived_at);
        $board->set('showArchived', true)->assertSee('Archived')
            ->call('setArchived', 'vehicle', $vehicle->id, false)->assertHasNoErrors();
        $this->assertNull($vehicle->fresh()->archived_at);
        $this->assertNotNull($dispatch->fresh()->cancelled_at);
    }

    public function test_conflicting_vehicle_or_driver_is_blocked_across_midnight_and_adjacent_boundary_is_allowed(): void
    {
        $actor = $this->actor();
        $roster = app(FleetRosterService::class);
        $booking = $this->booking($actor);
        $vehicleOne = $roster->saveVehicle($actor, null, $this->vehicleData('CAR-01'));
        $vehicleTwo = $roster->saveVehicle($actor, null, $this->vehicleData('CAR-02'));
        $driverOne = $roster->saveDriver($actor, null, ['name' => 'One']);
        $driverTwo = $roster->saveDriver($actor, null, ['name' => 'Two']);
        $start = CarbonImmutable::now('Asia/Karachi')->addDay()->setTime(23, 0);
        $overlap = fn (int $v, int $d) => $this->dispatchData($booking, $v, $d, $start->addHours(2), 3);

        $roster->schedule($actor, $this->dispatchData($booking, $vehicleOne->id, $driverOne->id, $start, 3));
        foreach ([[$vehicleOne->id, $driverTwo->id], [$vehicleTwo->id, $driverOne->id]] as [$v, $d]) {
            try {
                $roster->schedule($actor, $overlap($v, $d));
                $this->fail('An overlapping assignment was saved.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('startsAt', $exception->errors());
            }
        }

        $adjacent = $roster->schedule($actor, $this->dispatchData($booking, $vehicleOne->id, $driverOne->id, $start->addHours(3)));
        $this->assertSame($vehicleOne->id, $adjacent->car_fleet_id);
        $this->assertDatabaseCount('fleet_dispatches', 2);
    }

    public function test_other_tenants_and_read_only_staff_cannot_mutate_roster(): void
    {
        $this->withoutVite();
        $actor = $this->actor();
        $other = $this->actor();
        $roster = app(FleetRosterService::class);
        $vehicle = $roster->saveVehicle($other, null, $this->vehicleData('PRIVATE 01'));
        Livewire::actingAs($actor)->test(VendorFleetRoster::class)
            ->assertDontSee('PRIVATE 01')->call('editVehicle', $vehicle->id)->assertStatus(404);

        $viewer = User::factory()->create(['tenant_id' => $actor->tenant_id, 'status' => 'ACTIVE', 'role' => 'ROLE_SERVICE_STAFF']);
        Livewire::actingAs($viewer)->test(VendorFleetRoster::class)
            ->assertDontSee('Save vehicle')->call('setArchived', 'vehicle', $vehicle->id, true)->assertForbidden();

        $this->assertNull($vehicle->fresh()->archived_at);
        Livewire::actingAs($this->actor('clothing-fashion'))->test(VendorFleetRoster::class)->assertForbidden();
    }

    public function test_assignments_reject_cross_tenant_and_archived_assets_and_preserve_snapshots_after_edits(): void
    {
        $actor = $this->actor();
        $other = $this->actor();
        $roster = app(FleetRosterService::class);
        $vehicle = $roster->saveVehicle($actor, null, $this->vehicleData('KEEP 42'));
        $driver = $roster->saveDriver($actor, null, ['name' => 'Original']);
        $book = $this->booking($actor);
        $otherBook = $this->booking($other);
        $otherDriver = $roster->saveDriver($other, null, ['name' => 'Other']);
        $roster->archiveAsset($actor, 'driver', $driver->id, true);

        foreach ([$this->dispatchData($otherBook, $vehicle->id, $driver->id), $this->dispatchData($book, $vehicle->id, $otherDriver->id), $this->dispatchData($book, $vehicle->id, $driver->id)] as $invalid) {
            try {
                $roster->schedule($actor, $invalid);
                $this->fail('An invalid assignment was saved.');
            } catch (ModelNotFoundException) {
                $this->assertDatabaseCount('fleet_dispatches', 0);
            }
        }

        $roster->archiveAsset($actor, 'driver', $driver->id, false);
        $dispatch = $roster->schedule($actor, $this->dispatchData($book, $vehicle->id, $driver->id));
        $roster->saveDriver($actor, $driver->id, ['name' => 'Edited']);
        $this->assertSame('Original', $dispatch->fresh()->driver_name);

        $book->update(['status' => 'CANCELLED']);
        $roster->archiveAsset($actor, 'vehicle', $vehicle->id, true);
        $this->assertNotNull($vehicle->fresh()->archived_at);
        $this->assertSame('Original', $dispatch->fresh()->driver_name);
    }

    public function test_maintenance_blocks_dispatch_until_cancelled_and_preserves_booking_reference(): void
    {
        $this->withoutVite();
        $actor = $this->actor();
        $roster = app(FleetRosterService::class);
        $booking = $this->booking($actor);
        $vehicle = $roster->saveVehicle($actor, null, $this->vehicleData('SERVICE-01'));
        $driver = $roster->saveDriver($actor, null, ['name' => 'Driver']);
        $start = CarbonImmutable::now('Asia/Karachi')->addDay()->setTime(23, 0);

        $board = Livewire::actingAs($actor)->test(VendorFleetRoster::class)
            ->assertSee('Vehicle maintenance')
            ->set('maintenance', $this->maintenanceData($vehicle->id, $start, 3))
            ->call('scheduleMaintenance')->assertHasNoErrors()->assertSee('Annual service');
        $window = FleetMaintenanceWindow::query()->sole();
        $this->assertSame($start->utc()->toDateTimeString(), $window->starts_at);
        $this->assertSame($start->addHours(3)->utc()->toDateTimeString(), $window->ends_at);

        $dispatch = $this->dispatchData($booking, $vehicle->id, $driver->id, $start->addHours(1));
        $board->set('dispatchForm', $dispatch)->call('scheduleDispatch')->assertHasErrors('startsAt');
        $this->assertDatabaseCount('fleet_dispatches', 0);

        $board->call('cancelMaintenance', $window->id)->assertHasNoErrors()->assertSee('Maintenance cancelled.');
        $board->set('dispatchForm', $dispatch)->call('scheduleDispatch')->assertHasNoErrors()->assertSee('Dispatch scheduled.');

        $this->assertSame($booking->booking_reference, FleetDispatch::query()->sole()->booking_reference);
        $this->assertNotNull($window->fresh()->cancelled_at);
        $this->assertDatabaseCount('fleet_maintenance_windows', 1);
    }

    public function test_maintenance_rejects_already_booked_dispatch_and_overlapping_windows_but_allows_other_vehicles_and_boundaries(): void
    {
        $actor = $this->actor();
        $roster = app(FleetRosterService::class);
        $booking = $this->booking($actor);
        $first = $roster->saveVehicle($actor, null, $this->vehicleData('SERVICE-01'));
        $second = $roster->saveVehicle($actor, null, $this->vehicleData('SERVICE-02'));
        $driver = $roster->saveDriver($actor, null, ['name' => 'Driver']);
        $start = CarbonImmutable::now('Asia/Karachi')->addDay()->setTime(23, 0);

        $dispatch = $roster->schedule($actor, $this->dispatchData($booking, $first->id, $driver->id, $start, 3));
        $board = Livewire::actingAs($actor)->test(VendorFleetRoster::class)
            ->set('maintenance', $this->maintenanceData($first->id, $start->addHours(1)))
            ->call('scheduleMaintenance')->assertHasErrors('startsAt')
            ->set('maintenance', $this->maintenanceData($second->id, $start->addHours(1)))
            ->call('scheduleMaintenance')->assertHasNoErrors()
            ->set('maintenance', $this->maintenanceData($first->id, $start->addHours(3)))
            ->call('scheduleMaintenance')->assertHasNoErrors()
            ->set('maintenance', $this->maintenanceData($first->id, $start->addHours(4)))
            ->call('scheduleMaintenance')->assertHasErrors('startsAt');

        $this->assertDatabaseCount('fleet_maintenance_windows', 2);

        $roster->cancel($actor, $dispatch->id);
        $board->set('maintenance', $this->maintenanceData($first->id, $start->addHours(1)))
            ->call('scheduleMaintenance')->assertHasNoErrors();
        $this->assertDatabaseCount('fleet_maintenance_windows', 3);
    }

    public function test_maintenance_enforces_tenant_and_staff_write_permissions(): void
    {
        $actor = $this->actor();
        $other = $this->actor();
        $roster = app(FleetRosterService::class);
        $vehicle = $roster->saveVehicle($other, null, $this->vehicleData('FOREIGN-01'));
        $start = CarbonImmutable::now('Asia/Karachi')->addDay()->setTime(23, 0);
        $data = $this->maintenanceData($vehicle->id, $start);
        $window = $roster->scheduleMaintenance($other, $data);
        $ownVehicle = $roster->saveVehicle($actor, null, $this->vehicleData('OWN-01'));

        Livewire::actingAs($actor)->test(VendorFleetRoster::class)
            ->assertDontSee('FOREIGN-01')
            ->call('cancelMaintenance', $window->id)->assertStatus(404);

        Livewire::actingAs($actor)->test(VendorFleetRoster::class)
            ->set('maintenance', $data)->call('scheduleMaintenance')->assertStatus(404);

        $viewer = User::factory()->create(['tenant_id' => $actor->tenant_id, 'status' => 'ACTIVE', 'role' => 'ROLE_SERVICE_STAFF']);
        Livewire::actingAs($viewer)->test(VendorFleetRoster::class)
            ->assertDontSee('Block vehicle time')
            ->set('maintenance', $this->maintenanceData($ownVehicle->id, $start))
            ->call('scheduleMaintenance')->assertForbidden();

        $this->assertNull($window->fresh()->cancelled_at);
        $this->assertDatabaseCount('fleet_maintenance_windows', 1);
    }

    public function test_maintenance_rejects_invalid_or_elapsed_times(): void
    {
        $actor = $this->actor();
        $roster = app(FleetRosterService::class);
        $vehicle = $roster->saveVehicle($actor, null, $this->vehicleData('SERVICE 01'));
        $past = CarbonImmutable::now('Asia/Karachi')->subDays(2)->setTime(23, 0);
        $future = CarbonImmutable::now('Asia/Karachi')->addDays(2)->setTime(23, 0);

        Livewire::actingAs($actor)->test(VendorFleetRoster::class)
            ->set('maintenance', $this->maintenanceData($vehicle->id, $past))
            ->call('scheduleMaintenance')->assertHasErrors('endsAt')
            ->set('maintenance', $this->maintenanceData($vehicle->id, $future, 0))
            ->call('scheduleMaintenance')->assertHasErrors('endsAt')
            ->set('maintenance.startsAt', 'not-a-time')
            ->call('scheduleMaintenance')->assertHasErrors('startsAt');

        $this->assertDatabaseCount('fleet_maintenance_windows', 0);
    }

    private function maintenanceData(int $vehicle, CarbonImmutable $start, int $hours = 2): array
    {
        return [
            'vehicleId' => $vehicle, 'reason' => 'Annual service',
            'startsAt' => $start->format('Y-m-d\TH:i'), 'endsAt' => $start->addHours($hours)->format('Y-m-d\TH:i'),
        ];
    }

    private function actor(string $slug = 'transport'): User
    {
        $category = VendorCategory::firstOrCreate(['slug' => $slug], ['name' => ucfirst($slug), 'booking_mode' => 'REQUEST_QUOTE']);
        $tenant = Tenant::create([
            'name' => 'Fleet Test',
            'slug' => 'fleet-test-'.uniqid(),
            'business_type' => 'vendor',
            'vendor_category_id' => $category->id,
            'is_active' => true,
            'verification_status' => 'APPROVED',
            'subscription_status' => 'ACTIVE',
            'subscription_expires_at' => now()->addMonth(),
            'timezone' => 'Asia/Karachi',
        ]);

        return User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'ROLE_TENANT_OWNER', 'status' => 'ACTIVE']);
    }

    private function booking(User $actor): ServiceBooking
    {
        return ServiceBooking::create([
            'tenant_id' => $actor->tenant_id,
            'customer_id' => $actor->id,
            'booking_reference' => ServiceBooking::generateReference(),
            'event_name' => 'Transport test',
            'event_date' => now()->addDay()->toDateString(),
            'status' => 'CONFIRMED',
        ]);
    }

    private function vehicleData(string $plate): array
    {
        return ['model' => 'Test Van', 'color' => 'Ivory', 'registration_number' => $plate, 'capacity' => 8, 'hourly_rate' => '900.00', 'is_available' => true];
    }

    private function dispatchData(ServiceBooking $booking, int $vehicle, int $driver, ?CarbonImmutable $start = null, int $hours = 2): array
    {
        $start ??= CarbonImmutable::now('Asia/Karachi')->addDays(2)->setTime(17, 0);

        return [
            'bookingId' => $booking->id, 'vehicleId' => $vehicle, 'driverId' => $driver,
            'startsAt' => $start->format('Y-m-d\TH:i'), 'endsAt' => $start->addHours($hours)->format('Y-m-d\TH:i'),
        ];
    }
}
