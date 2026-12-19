<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\CarFleet;
use App\Models\FleetDispatch;
use App\Models\FleetDriver;
use App\Models\FleetMaintenanceWindow;
use App\Models\ServiceBooking;
use App\Models\Tenant;
use App\Models\User;
use App\Support\PermissionMatrix;
use App\Support\TenantAccess;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FleetRosterService
{
    public const BOOKABLE_STATUSES = ['ACCEPTED', 'CONFIRMED', 'IN_PROGRESS'];

    public function tenant(User $actor, bool $write = false): Tenant
    {
        abort_unless($actor->tenant_id && $actor->status === 'ACTIVE' && ! $actor->isCustomer() && ! $actor->isBranchScoped()
            && PermissionMatrix::userCan($actor, 'service-bookings.view')
            && (! $write || PermissionMatrix::userCan($actor, 'service-bookings.update')), 403);

        $tenant = Tenant::query()->with('vendorCategory')->findOrFail($actor->tenant_id);
        abort_unless($tenant->is_active && $tenant->vendorCategory?->slug === 'transport' && ! TenantAccess::isLocked($tenant), 403);

        return $tenant;
    }

    public function saveVehicle(User $actor, ?int $id, array $data): CarFleet
    {
        $tenant = $this->tenant($actor, true);

        return DB::transaction(function () use ($tenant, $id, $data): CarFleet {
            $this->lockTenant($tenant);
            $vehicle = $id === null ? new CarFleet : $this->vehicles($tenant)->findOrFail($id);
            if (is_string($data['registration_number'] ?? null)) {
                $data['registration_number'] = strtoupper(trim($data['registration_number']));
            }
            $uniquePlate = Rule::unique('car_fleets', 'registration_number')->where('tenant_id', $tenant->id);
            if ($id !== null) {
                $uniquePlate->ignore($vehicle->id);
            }
            $data = Validator::make($data, [
                'model' => ['required', 'string', 'max:100'],
                'color' => ['required', 'string', 'max:50'],
                'registration_number' => ['required', 'string', 'max:32', 'regex:/^[A-Z0-9]+(?:[ -][A-Z0-9]+)*$/', $uniquePlate],
                'capacity' => ['required', 'integer', 'between:1,150'],
                'hourly_rate' => ['required', 'numeric', 'decimal:0,2', 'between:0,999999.99'],
                'is_available' => ['required', 'boolean'],
            ])->validate();

            if ($id !== null && ! $data['is_available']) {
                $this->assertNoUpcoming($tenant, 'car_fleet_id', $id, 'vehicle');
            }

            // Keep the legacy chauffeur_name and ID so older relationships remain valid.
            $vehicle->fill($data)->forceFill([
                'registration_number' => $data['registration_number'],
                'tenant_id' => $tenant->id,
            ])->save();
            AuditLog::log('FLEET_VEHICLE_SAVED', 'Fleet vehicle saved.', $tenant->id, CarFleet::class, (string) $vehicle->id);

            return $vehicle;
        });
    }

    public function saveDriver(User $actor, ?int $id, array $data): FleetDriver
    {
        $tenant = $this->tenant($actor, true);
        $data = Validator::make($data, [
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+(). -]+$/'],
        ])->validate();

        return DB::transaction(function () use ($tenant, $id, $data): FleetDriver {
            $this->lockTenant($tenant);
            $driver = $id === null ? new FleetDriver : $this->drivers($tenant)->findOrFail($id);
            $driver->fill($data + ['tenant_id' => $tenant->id])->save();
            AuditLog::log('FLEET_DRIVER_SAVED', 'Fleet driver saved.', $tenant->id, FleetDriver::class, (string) $driver->id);

            return $driver;
        });
    }

    public function archiveAsset(User $actor, string $type, int $id, bool $archive): void
    {
        $tenant = $this->tenant($actor, true);
        DB::transaction(function () use ($tenant, $type, $id, $archive): void {
            $this->lockTenant($tenant);
            $column = match ($type) {
                'vehicle' => 'car_fleet_id',
                'driver' => 'fleet_driver_id',
                default => abort(404),
            };
            $asset = ($type === 'vehicle' ? $this->vehicles($tenant) : $this->drivers($tenant))->findOrFail($id);
            if ($archive) {
                $this->assertNoUpcoming($tenant, $column, $id, $type);
            }
            $asset->forceFill(['archived_at' => $archive ? now() : null])->save();
            AuditLog::log($archive ? 'FLEET_ASSET_ARCHIVED' : 'FLEET_ASSET_RESTORED', 'Fleet '.$type.' status changed.', $tenant->id, $asset::class, (string) $asset->id);
        });
    }

    public function schedule(User $actor, array $data): FleetDispatch
    {
        $tenant = $this->tenant($actor, true);
        $data = Validator::make($data, [
            'bookingId' => ['required', 'uuid'],
            'vehicleId' => ['required', 'integer', 'min:1'],
            'driverId' => ['required', 'integer', 'min:1'],
            'startsAt' => ['required', 'date_format:Y-m-d\TH:i'],
            'endsAt' => ['required', 'date_format:Y-m-d\TH:i'],
        ])->validate();

        [$start, $end] = $this->localInterval($data, $tenant, 'Return', 'departure');

        return DB::transaction(function () use ($tenant, $data, $start, $end): FleetDispatch {
            $this->lockTenant($tenant);
            $booking = ServiceBooking::query()->where('tenant_id', $tenant->id)
                ->whereIn('status', self::BOOKABLE_STATUSES)->lockForUpdate()->findOrFail($data['bookingId']);
            $vehicle = $this->vehicles($tenant)->whereNull('archived_at')->where('is_available', true)->findOrFail($data['vehicleId']);
            $driver = $this->drivers($tenant)->whereNull('archived_at')->findOrFail($data['driverId']);
            if ($this->overlapping($this->blockingMaintenance($tenant), $start, $end)->where('car_fleet_id', $vehicle->id)->exists()) {
                throw ValidationException::withMessages(['startsAt' => 'This vehicle has scheduled maintenance during that time.']);
            }

            $conflict = $this->overlapping($this->blockingDispatches($tenant), $start, $end)
                ->where(fn (Builder $query) => $query->where('car_fleet_id', $vehicle->id)->orWhere('fleet_driver_id', $driver->id))
                ->exists();

            if ($conflict) {
                throw ValidationException::withMessages(['startsAt' => 'This vehicle or driver already has a dispatch during that time.']);
            }

            $dispatch = FleetDispatch::create([
                'tenant_id' => $tenant->id,
                'service_booking_id' => $booking->id,
                'car_fleet_id' => $vehicle->id,
                'fleet_driver_id' => $driver->id,
                'booking_reference' => $booking->booking_reference,
                'vehicle_label' => $this->vehicleLabel($vehicle),
                'driver_name' => $driver->name,
                'starts_at' => $start->toDateTimeString(),
                'ends_at' => $end->toDateTimeString(),
            ]);
            AuditLog::log('FLEET_DISPATCH_SCHEDULED', 'Fleet dispatch scheduled.', $tenant->id, FleetDispatch::class, (string) $dispatch->id);

            return $dispatch;
        });
    }

    public function cancel(User $actor, int $id): void
    {
        $tenant = $this->tenant($actor, true);
        DB::transaction(function () use ($tenant, $id): void {
            $this->lockTenant($tenant);
            $dispatch = FleetDispatch::query()->where('tenant_id', $tenant->id)->findOrFail($id);
            if ($dispatch->cancelled_at === null) {
                $dispatch->update(['cancelled_at' => now()]);
                AuditLog::log('FLEET_DISPATCH_CANCELLED', 'Fleet dispatch cancelled.', $tenant->id, FleetDispatch::class, (string) $dispatch->id);
            }
        });
    }

    public function scheduleMaintenance(User $actor, array $data): FleetMaintenanceWindow
    {
        $tenant = $this->tenant($actor, true);
        if (is_string($data['reason'] ?? null)) {
            $data['reason'] = trim($data['reason']);
        }
        $data = Validator::make($data, [
            'vehicleId' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:120'],
            'startsAt' => ['required', 'date_format:Y-m-d\TH:i'],
            'endsAt' => ['required', 'date_format:Y-m-d\TH:i'],
        ])->validate();

        [$start, $end] = $this->localInterval($data, $tenant, 'Maintenance end', 'its start');

        return DB::transaction(function () use ($tenant, $data, $start, $end): FleetMaintenanceWindow {
            $this->lockTenant($tenant);
            $vehicle = $this->vehicles($tenant)->whereNull('archived_at')->findOrFail($data['vehicleId']);

            if ($this->overlapping($this->blockingDispatches($tenant), $start, $end)->where('car_fleet_id', $vehicle->id)->exists()) {
                throw ValidationException::withMessages(['startsAt' => 'This vehicle already has a booked dispatch during that time.']);
            }
            if ($this->overlapping($this->blockingMaintenance($tenant), $start, $end)->where('car_fleet_id', $vehicle->id)->exists()) {
                throw ValidationException::withMessages(['startsAt' => 'This vehicle already has a maintenance window during that time.']);
            }

            $window = FleetMaintenanceWindow::create([
                'tenant_id' => $tenant->id,
                'car_fleet_id' => $vehicle->id,
                'vehicle_label' => $this->vehicleLabel($vehicle),
                'reason' => $data['reason'],
                'starts_at' => $start->toDateTimeString(),
                'ends_at' => $end->toDateTimeString(),
            ]);
            AuditLog::log('FLEET_MAINTENANCE_SCHEDULED', 'Fleet maintenance window scheduled.', $tenant->id, FleetMaintenanceWindow::class, (string) $window->id);

            return $window;
        });
    }

    public function cancelMaintenance(User $actor, int $id): void
    {
        $tenant = $this->tenant($actor, true);

        DB::transaction(function () use ($tenant, $id): void {
            $this->lockTenant($tenant);
            $window = $this->maintenance($tenant)->findOrFail($id);
            if ($window->cancelled_at !== null) {
                return;
            }

            if (CarbonImmutable::parse($window->ends_at, 'UTC')->isPast()) {
                throw ValidationException::withMessages(['endsAt' => 'An elapsed window cannot be cancelled.']);
            }

            $window->update(['cancelled_at' => now()]);
            AuditLog::log('FLEET_MAINTENANCE_CANCELLED', 'Fleet maintenance window cancelled.', $tenant->id, FleetMaintenanceWindow::class, (string) $window->id);
        });
    }

    public function maintenance(Tenant $tenant): Builder
    {
        return FleetMaintenanceWindow::query()->where('tenant_id', $tenant->id);
    }

    public function vehicles(Tenant $tenant): Builder
    {
        return CarFleet::query()->where('tenant_id', $tenant->id);
    }

    public function drivers(Tenant $tenant): Builder
    {
        return FleetDriver::query()->where('tenant_id', $tenant->id);
    }

    public function zone(Tenant $tenant): string
    {
        return in_array($tenant->timezone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)
            ? $tenant->timezone : (string) config('app.timezone', 'UTC');
    }

    private function localInterval(array $data, Tenant $tenant, string $endLabel, string $startLabel): array
    {
        $start = $this->parseLocal($data['startsAt'], $tenant, 'startsAt');
        $end = $this->parseLocal($data['endsAt'], $tenant, 'endsAt');

        if ($start >= $end) {
            throw ValidationException::withMessages(['endsAt' => "{$endLabel} must be after {$startLabel}."]);
        }
        if ($end <= CarbonImmutable::now('UTC')) {
            throw ValidationException::withMessages(['endsAt' => "{$endLabel} must be in the future."]);
        }

        return [$start, $end];
    }

    private function vehicleLabel(CarFleet $vehicle): string
    {
        return $vehicle->model.($vehicle->registration_number ? ' · '.$vehicle->registration_number : '');
    }

    private function overlapping(Builder $query, CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        // Half-open intervals allow one job to start when the other ends.
        return $query->where('starts_at', '<', $end->toDateTimeString())
            ->where('ends_at', '>', $start->toDateTimeString());
    }

    private function blockingMaintenance(Tenant $tenant): Builder
    {
        return $this->maintenance($tenant)->whereNull('cancelled_at');
    }

    private function parseLocal(string $value, Tenant $tenant, string $field): CarbonImmutable
    {
        $date = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $value, $this->zone($tenant));
        if (! $date instanceof CarbonImmutable || $date->format('Y-m-d\TH:i') !== $value) {
            throw ValidationException::withMessages([$field => 'Enter a valid local date and time.']);
        }

        return $date->utc();
    }

    private function assertNoUpcoming(Tenant $tenant, string $column, int $id, string $label): void
    {
        if ($this->blockingDispatches($tenant)->where($column, $id)->where('ends_at', '>', CarbonImmutable::now('UTC')->toDateTimeString())->exists()) {
            throw ValidationException::withMessages(['asset' => 'Cancel or complete upcoming dispatches before taking this '.$label.' out of service.']);
        }
    }

    private function blockingDispatches(Tenant $tenant): Builder
    {
        return FleetDispatch::query()->where('tenant_id', $tenant->id)->whereNull('cancelled_at')
            ->whereHas('serviceBooking', fn (Builder $query) => $query->whereIn('status', self::BOOKABLE_STATUSES));
    }

    private function lockTenant(Tenant $tenant): void
    {
        // Stable lock shared by all fleet writes, including across adjacent dates.
        Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
    }
}
