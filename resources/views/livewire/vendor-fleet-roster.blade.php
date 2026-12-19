<div class="mx-auto max-w-7xl space-y-6 p-4 sm:p-8">
    <header class="rounded-2xl border border-[#C6A15B]/40 bg-[#171513] p-6 text-white sm:p-9">
        <p class="text-xs font-semibold uppercase tracking-[0.2em] text-[#DCC796]">Transport operations</p>
        <h1 class="mt-2 font-serif-luxury text-3xl sm:text-4xl">Fleet &amp; driver roster</h1>
        <p class="mt-2 max-w-2xl text-sm text-stone-300">Manage reusable vehicles and drivers. Schedule them from your existing bookings without overlapping dispatches.</p>
        <a href="{{ route('vendor.operations') }}" class="mt-5 inline-flex rounded-lg border border-[#C6A15B]/50 px-4 py-2 text-sm text-[#E8DCBE] hover:bg-white/10">Category operations</a>
    </header>

    @if ($notice)
        <p role="status" class="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-900">{{ $notice }}</p>
    @endif
    @if ($errors->any())
        <ul role="alert" class="list-inside list-disc rounded-lg bg-red-50 p-3 text-sm text-red-900">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <label class="flex items-center gap-2 text-sm font-medium">
        <input type="checkbox" wire:model.live="showArchived" class="rounded border-stone-400">
        Include archived vehicles and drivers
    </label>

    <div class="grid gap-6 lg:grid-cols-2">
        <section aria-labelledby="roster-vehicles" class="space-y-4 rounded-2xl border border-stone-200 bg-white p-5 text-stone-900">
            <h2 id="roster-vehicles" class="font-serif-luxury text-2xl">Vehicles</h2>
            @if ($canWrite)
                <form wire:submit="saveVehicle" class="grid grid-cols-2 gap-3 rounded-xl bg-stone-50 p-4 text-sm">
                    <p class="col-span-2 font-semibold">{{ $editingVehicle ? 'Edit vehicle' : 'Add vehicle' }}</p>
                    <label class="space-y-1">Model
                        <input type="text" wire:model="vehicle.model" maxlength="100" required class="block w-full rounded-lg border border-stone-300 px-3 py-2">
                    </label>
                    <label class="space-y-1">Registration
                        <input type="text" wire:model="vehicle.registration_number" maxlength="32" required class="block w-full rounded-lg border border-stone-300 px-3 py-2">
                    </label>
                    <label class="space-y-1">Color
                        <input type="text" wire:model="vehicle.color" maxlength="50" required class="block w-full rounded-lg border border-stone-300 px-3 py-2">
                    </label>
                    <label class="space-y-1">Passenger capacity
                        <input type="number" wire:model="vehicle.capacity" min="1" max="150" required class="block w-full rounded-lg border border-stone-300 px-3 py-2">
                    </label>
                    <label class="space-y-1">Hourly rate
                        <input type="number" wire:model="vehicle.hourly_rate" min="0" max="999999.99" step="0.01" required class="block w-full rounded-lg border border-stone-300 px-3 py-2">
                    </label>
                    <label class="flex self-end items-center gap-2 py-2"><input type="checkbox" wire:model="vehicle.is_available"> Available</label>
                    <div class="col-span-2 flex gap-3">
                        <button type="submit" wire:loading.attr="disabled" class="rounded-lg bg-[#171513] px-4 py-2 font-semibold text-[#E8DCBE]">Save vehicle</button>
                        @if ($editingVehicle)
                            <button type="button" wire:click="clearVehicle" class="text-sm underline">Cancel edit</button>
                        @endif
                    </div>
                </form>
            @endif
            <ul class="divide-y divide-stone-100 text-sm">
                @forelse ($vehicles as $item)
                    <li wire:key="fleet-vehicle-{{ $item->id }}" class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <div>
                            <p class="font-semibold">{{ $item->model }}</p>
                            <p class="text-stone-600">{{ $item->registration_number ?: 'Registration not recorded' }} · {{ $item->capacity }} passengers</p>
                            <p>{{ $item->archived_at ? 'Archived' : ($item->is_available ? 'Available' : 'Unavailable') }}</p>
                        </div>
                        @if ($canWrite)
                            <div class="flex gap-3">
                                <button type="button" wire:click="editVehicle({{ $item->id }})" class="underline">Edit</button>
                                <button type="button" wire:click="setArchived('vehicle', {{ $item->id }}, {{ $item->archived_at ? 'false' : 'true' }})" class="underline">{{ $item->archived_at ? 'Restore' : 'Archive' }}</button>
                            </div>
                        @endif
                    </li>
                @empty
                    <li class="py-3 text-stone-600">No vehicles to show.</li>
                @endforelse
            </ul>
            {{ $vehicles->links() }}
        </section>

        <section aria-labelledby="roster-drivers" class="space-y-4 rounded-2xl border border-stone-200 bg-white p-5 text-stone-900">
            <h2 id="roster-drivers" class="font-serif-luxury text-2xl">Drivers</h2>
            @if ($canWrite)
                <form wire:submit="saveDriver" class="grid gap-3 rounded-xl bg-stone-50 p-4 text-sm sm:grid-cols-2">
                    <p class="font-semibold sm:col-span-2">{{ $editingDriver ? 'Edit driver' : 'Add driver' }}</p>
                    <label class="space-y-1">Driver name
                        <input type="text" wire:model="driver.name" maxlength="100" required class="block w-full rounded-lg border border-stone-300 px-3 py-2">
                    </label>
                    <label class="space-y-1">Phone (optional)
                        <input type="tel" wire:model="driver.phone" maxlength="30" class="block w-full rounded-lg border border-stone-300 px-3 py-2">
                    </label>
                    <div class="flex gap-3 sm:col-span-2">
                        <button type="submit" wire:loading.attr="disabled" class="rounded-lg bg-[#171513] px-4 py-2 font-semibold text-[#E8DCBE]">Save driver</button>
                        @if ($editingDriver)
                            <button type="button" wire:click="clearDriver" class="text-sm underline">Cancel edit</button>
                        @endif
                    </div>
                </form>
            @endif
            <ul class="divide-y divide-stone-100 text-sm">
                @forelse ($drivers as $item)
                    <li wire:key="fleet-driver-{{ $item->id }}" class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <div>
                            <p class="font-semibold">{{ $item->name }}</p>
                            <p class="text-stone-600">{{ $item->archived_at ? 'Archived' : 'Active' }}{{ $canWrite && $item->phone ? ' · '.$item->phone : '' }}</p>
                        </div>
                        @if ($canWrite)
                            <div class="flex gap-3">
                                <button type="button" wire:click="editDriver({{ $item->id }})" class="underline">Edit</button>
                                <button type="button" wire:click="setArchived('driver', {{ $item->id }}, {{ $item->archived_at ? 'false' : 'true' }})" class="underline">{{ $item->archived_at ? 'Restore' : 'Archive' }}</button>
                            </div>
                        @endif
                    </li>
                @empty
                    <li class="py-3 text-stone-600">No drivers to show.</li>
                @endforelse
            </ul>
            {{ $drivers->links() }}
        </section>
    </div>

    <section aria-labelledby="roster-maintenance" class="space-y-4 rounded-2xl border border-stone-200 bg-white p-5 text-stone-900">
        <h2 id="roster-maintenance" class="font-serif-luxury text-2xl">Vehicle maintenance</h2>
        <p class="text-sm text-stone-600">Set time aside for servicing. A vehicle cannot be dispatched during maintenance, and a booked dispatch cannot be overwritten. Times use {{ $zone }}.</p>
        @if ($canWrite)
            <form wire:submit="scheduleMaintenance" class="grid gap-3 rounded-xl bg-stone-50 p-4 text-sm md:grid-cols-2">
                <label class="space-y-1">Vehicle to service
                    <select wire:model="maintenance.vehicleId" required class="block w-full rounded-lg border border-stone-300 px-3 py-2">
                        <option value="">Choose a vehicle</option>
                        @foreach ($maintenanceVehicles as $item)
                            <option value="{{ $item->id }}">{{ $item->model }}{{ $item->registration_number ? ' · '.$item->registration_number : '' }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="space-y-1">Reason for maintenance
                    <input type="text" wire:model="maintenance.reason" maxlength="120" placeholder="e.g. Annual service" required class="block w-full rounded-lg border border-stone-300 px-3 py-2">
                </label>
                <label class="space-y-1">Maintenance start
                    <input type="datetime-local" wire:model="maintenance.startsAt" required class="block w-full rounded-lg border border-stone-300 px-3 py-2">
                </label>
                <label class="space-y-1">Maintenance end
                    <input type="datetime-local" wire:model="maintenance.endsAt" required class="block w-full rounded-lg border border-stone-300 px-3 py-2">
                </label>
                <button type="submit" wire:loading.attr="disabled" wire:target="scheduleMaintenance" class="w-fit rounded-lg bg-[#171513] px-4 py-2 font-semibold text-[#E8DCBE]">Block vehicle time</button>
            </form>
        @endif

        <ul class="divide-y divide-stone-100 text-sm">
            @forelse ($maintenanceWindows as $item)
                @php
                    $start = \Carbon\CarbonImmutable::parse($item->starts_at, 'UTC')->setTimezone($zone);
                    $end = \Carbon\CarbonImmutable::parse($item->ends_at, 'UTC')->setTimezone($zone);
                    $elapsed = $end->isPast();
                @endphp
                <li wire:key="fleet-maintenance-{{ $item->id }}" class="flex flex-wrap items-start justify-between gap-3 py-4">
                    <div>
                        <p class="font-semibold">{{ $item->vehicle_label }} · {{ $item->reason }}</p>
                        <p class="text-stone-600">{{ $start->format('M j, Y H:i') }} to {{ $end->format('M j, Y H:i') }}</p>
                        <p>{{ $item->cancelled_at ? 'Cancelled' : ($elapsed ? 'Elapsed' : ($start->isPast() ? 'In progress' : 'Scheduled')) }}</p>
                    </div>
                    @if ($canWrite && ! $item->cancelled_at && ! $elapsed)
                        <button type="button" wire:click="cancelMaintenance({{ $item->id }})" wire:confirm="Cancel this maintenance window and release the vehicle for dispatch?" class="rounded-lg border border-stone-300 px-3 py-2 underline">Cancel maintenance</button>
                    @endif
                </li>
            @empty
                <li class="py-3 text-stone-600">No maintenance windows have been scheduled.</li>
            @endforelse
        </ul>
        {{ $maintenanceWindows->links() }}
    </section>

    <section aria-labelledby="roster-dispatches" class="space-y-4 rounded-2xl border border-stone-200 bg-white p-5 text-stone-900">
        <h2 id="roster-dispatches" class="font-serif-luxury text-2xl">Booking dispatches</h2>
        <p class="text-sm text-stone-600">Times use {{ $zone }}. Cancelling a dispatch releases its vehicle and driver without deleting its history.</p>
        @if ($canWrite)
            <label class="block max-w-md text-sm">Filter older bookings by exact reference
                <input type="search" wire:model.live.debounce.350ms="bookingSearch" maxlength="100" class="mt-1 block w-full rounded-lg border border-stone-300 px-3 py-2">
            </label>
            <form wire:submit="scheduleDispatch" class="grid gap-3 rounded-xl bg-stone-50 p-4 text-sm md:grid-cols-3">
                <label class="space-y-1">Booking
                    <select wire:model="dispatchForm.bookingId" required class="block w-full rounded-lg border border-stone-300 px-3 py-2">
                        <option value="">Choose a booking</option>
                        @foreach ($bookings as $booking)
                            <option value="{{ $booking->id }}">{{ $booking->booking_reference }} · {{ $booking->event_name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="space-y-1">Vehicle
                    <select wire:model="dispatchForm.vehicleId" required class="block w-full rounded-lg border border-stone-300 px-3 py-2">
                        <option value="">Choose a vehicle</option>
                        @foreach ($eligibleVehicles as $item)
                            <option value="{{ $item->id }}">{{ $item->model }}{{ $item->registration_number ? ' · '.$item->registration_number : '' }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="space-y-1">Driver
                    <select wire:model="dispatchForm.driverId" required class="block w-full rounded-lg border border-stone-300 px-3 py-2">
                        <option value="">Choose a driver</option>
                        @foreach ($eligibleDrivers as $item)
                            <option value="{{ $item->id }}">{{ $item->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="space-y-1">Departure
                    <input type="datetime-local" wire:model="dispatchForm.startsAt" required class="block w-full rounded-lg border border-stone-300 px-3 py-2">
                </label>
                <label class="space-y-1">Return
                    <input type="datetime-local" wire:model="dispatchForm.endsAt" required class="block w-full rounded-lg border border-stone-300 px-3 py-2">
                </label>
                <button type="submit" wire:loading.attr="disabled" class="self-end rounded-lg bg-[#171513] px-4 py-2 font-semibold text-[#E8DCBE]">Schedule dispatch</button>
            </form>
        @endif

        <ul class="divide-y divide-stone-100 text-sm">
            @forelse ($dispatches as $item)
                <li wire:key="fleet-dispatch-{{ $item->id }}" class="flex flex-wrap items-start justify-between gap-3 py-4">
                    <div>
                        <p class="font-semibold">{{ $item->booking_reference }} · {{ $item->vehicle_label }} · {{ $item->driver_name }}</p>
                        <p class="text-stone-600">{{ \Carbon\CarbonImmutable::parse($item->starts_at, 'UTC')->setTimezone($zone)->format('M j, Y H:i') }} to {{ \Carbon\CarbonImmutable::parse($item->ends_at, 'UTC')->setTimezone($zone)->format('M j, Y H:i') }}</p>
                        <p>{{ $item->cancelled_at ? 'Cancelled' : ($item->serviceBooking?->status ? str($item->serviceBooking->status)->replace('_', ' ')->lower()->ucfirst() : 'Booking no longer active') }}</p>
                    </div>
                    @if ($canWrite && ! $item->cancelled_at && $item->serviceBooking && in_array($item->serviceBooking->status, \App\Services\FleetRosterService::BOOKABLE_STATUSES, true))
                        <button type="button" wire:click="cancelDispatch({{ $item->id }})" wire:confirm="Cancel this dispatch and release its vehicle and driver?" class="rounded-lg border border-stone-300 px-3 py-2 underline">Cancel dispatch</button>
                    @endif
                </li>
            @empty
                <li class="py-3 text-stone-600">No dispatches have been scheduled.</li>
            @endforelse
        </ul>
        {{ $dispatches->links() }}
    </section>
</div>
