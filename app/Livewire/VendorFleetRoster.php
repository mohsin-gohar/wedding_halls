<?php

namespace App\Livewire;

use App\Models\FleetDispatch;
use App\Models\ServiceBooking;
use App\Models\User;
use App\Services\FleetRosterService;
use App\Support\PermissionMatrix;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app', ['title' => 'Fleet & Driver Roster — Vendor ERP'])]
class VendorFleetRoster extends Component
{
    use WithPagination;

    #[Locked]
    public ?int $editingVehicle = null;

    #[Locked]
    public ?int $editingDriver = null;

    public array $vehicle = [
        'model' => '', 'color' => '', 'registration_number' => '',
        'capacity' => 4, 'hourly_rate' => '0.00', 'is_available' => true,
    ];

    public array $driver = ['name' => '', 'phone' => null];

    // Do not name this property "dispatch": Livewire reserves that browser alias.
    public array $dispatchForm = ['bookingId' => '', 'vehicleId' => '', 'driverId' => '', 'startsAt' => '', 'endsAt' => ''];

    public array $maintenance = ['vehicleId' => '', 'reason' => '', 'startsAt' => '', 'endsAt' => ''];

    public string $bookingSearch = '';

    public bool $showArchived = false;

    public string $notice = '';

    public function mount(FleetRosterService $roster): void
    {
        $roster->tenant($this->actor());
    }

    public function updatedShowArchived(): void
    {
        $this->resetPage('vehiclesPage');
        $this->resetPage('driversPage');
    }

    public function editVehicle(int $id, FleetRosterService $roster): void
    {
        $tenant = $roster->tenant($this->actor(), true);
        $vehicle = $roster->vehicles($tenant)->findOrFail($id);
        $this->editingVehicle = $vehicle->id;
        $this->vehicle = $vehicle->only(array_keys($this->vehicle));
        $this->resetValidation();
    }

    public function editDriver(int $id, FleetRosterService $roster): void
    {
        $tenant = $roster->tenant($this->actor(), true);
        $driver = $roster->drivers($tenant)->findOrFail($id);
        $this->editingDriver = $driver->id;
        $this->driver = $driver->only(array_keys($this->driver));
        $this->resetValidation();
    }

    public function clearVehicle(): void
    {
        $this->reset('editingVehicle', 'vehicle');
        $this->resetValidation();
    }

    public function clearDriver(): void
    {
        $this->reset('editingDriver', 'driver');
        $this->resetValidation();
    }

    public function saveVehicle(FleetRosterService $roster): void
    {
        $roster->saveVehicle($this->actor(), $this->editingVehicle, $this->vehicle);
        $this->clearVehicle();
        $this->resetPage('vehiclesPage');
        $this->notice = 'Vehicle saved.';
    }

    public function saveDriver(FleetRosterService $roster): void
    {
        $roster->saveDriver($this->actor(), $this->editingDriver, $this->driver);
        $this->clearDriver();
        $this->resetPage('driversPage');
        $this->notice = 'Driver saved.';
    }

    public function setArchived(string $type, int $id, bool $archive, FleetRosterService $roster): void
    {
        $this->resetValidation();
        $roster->archiveAsset($this->actor(), $type, $id, $archive);
        $this->notice = $archive ? 'Record archived.' : 'Record restored.';
    }

    public function scheduleDispatch(FleetRosterService $roster): void
    {
        $roster->schedule($this->actor(), $this->dispatchForm);
        $this->reset('dispatchForm', 'bookingSearch');
        $this->resetValidation();
        $this->resetPage('dispatchPage');
        $this->notice = 'Dispatch scheduled.';
    }

    public function cancelDispatch(int $id, FleetRosterService $roster): void
    {
        $roster->cancel($this->actor(), $id);
        $this->notice = 'Dispatch cancelled.';
    }

    public function scheduleMaintenance(FleetRosterService $roster): void
    {
        $roster->scheduleMaintenance($this->actor(), $this->maintenance);
        $this->reset('maintenance');
        $this->resetValidation();
        $this->resetPage('maintenancePage');
        $this->notice = 'Maintenance scheduled.';
    }

    public function cancelMaintenance(int $id, FleetRosterService $roster): void
    {
        $roster->cancelMaintenance($this->actor(), $id);
        $this->resetValidation();
        $this->notice = 'Maintenance cancelled.';
    }

    public function render(FleetRosterService $roster)
    {
        $actor = $this->actor();
        $tenant = $roster->tenant($actor);
        $canWrite = PermissionMatrix::userCan($actor, 'service-bookings.update');
        $bookings = collect();

        if ($canWrite) {
            $search = substr(trim($this->bookingSearch), 0, 100);
            $bookings = ServiceBooking::query()->where('tenant_id', $tenant->id)
                ->whereIn('status', FleetRosterService::BOOKABLE_STATUSES)
                ->when($search !== '', fn ($query) => $query->where('booking_reference', $search))
                ->orderByDesc('event_date')->orderBy('id')->limit(100)->get();
        }

        return view('livewire.vendor-fleet-roster', [
            'canWrite' => $canWrite,
            'zone' => $roster->zone($tenant),
            'bookings' => $bookings,
            'vehicles' => $roster->vehicles($tenant)->when(! $this->showArchived, fn ($query) => $query->whereNull('archived_at'))
                ->orderBy('model')->orderBy('id')->paginate(10, pageName: 'vehiclesPage'),
            'drivers' => $roster->drivers($tenant)->when(! $this->showArchived, fn ($query) => $query->whereNull('archived_at'))
                ->orderBy('name')->orderBy('id')->paginate(10, pageName: 'driversPage'),
            'eligibleVehicles' => $canWrite ? $roster->vehicles($tenant)->whereNull('archived_at')->where('is_available', true)->orderBy('model')->get() : collect(),
            'eligibleDrivers' => $canWrite ? $roster->drivers($tenant)->whereNull('archived_at')->orderBy('name')->get() : collect(),
            'maintenanceVehicles' => $canWrite ? $roster->vehicles($tenant)->whereNull('archived_at')->orderBy('model')->orderBy('id')->get() : collect(),
            'maintenanceWindows' => $roster->maintenance($tenant)->orderByDesc('starts_at')->orderByDesc('id')->paginate(15, pageName: 'maintenancePage'),
            'dispatches' => FleetDispatch::query()->where('tenant_id', $tenant->id)->with('serviceBooking:id,status')
                ->orderByDesc('starts_at')->orderByDesc('id')->paginate(15, pageName: 'dispatchPage'),
        ]);
    }

    private function actor(): User
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }
}
