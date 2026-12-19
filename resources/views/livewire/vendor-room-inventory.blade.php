<div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-8">
    <header class="overflow-hidden rounded-2xl border border-[#C6A15B]/20 bg-[#171513] px-6 py-8 text-white sm:px-9">
        <p class="text-xs font-semibold uppercase tracking-[.2em] text-[#C6A15B]">Hospitality workspace</p>
        <h1 class="mt-2 font-serif text-3xl sm:text-4xl">Room inventory</h1>
        <p class="mt-2 max-w-2xl text-sm text-stone-300">Manage rooms by property and assign stays to existing service bookings. This inventory does not change quotes, payments or public availability.</p>
    </header>

    @if ($feedback)
        <p role="status" class="rounded-xl border border-emerald-700/30 bg-emerald-50 p-3 text-sm text-emerald-900">{{ $feedback }}</p>
    @endif

    @if ($canManage)
        <section aria-labelledby="room-form-heading" class="rounded-2xl border border-stone-200 bg-white p-5 sm:p-7">
            <h2 id="room-form-heading" class="font-serif text-xl text-stone-900">{{ $editingRoomId ? 'Edit room' : 'Add a room' }}</h2>
            <form wire:submit="save" class="mt-4 space-y-4">
                <div class="grid gap-4 sm:grid-cols-3">
                    <label for="inventory-property" class="block space-y-1 text-sm font-medium text-stone-800">
                        <span>Property name</span>
                        <input id="inventory-property" wire:model="property_name" type="text" maxlength="120" required class="w-full rounded-md border border-stone-300 px-3 py-2 text-stone-900">
                        @error('property_name') <span role="alert" class="block text-xs text-red-700">{{ $message }}</span> @enderror
                    </label>
                    <label for="inventory-number" class="block space-y-1 text-sm font-medium text-stone-800">
                        <span>Room number or code</span>
                        <input id="inventory-number" wire:model="room_number" type="text" maxlength="60" required class="w-full rounded-md border border-stone-300 px-3 py-2 text-stone-900">
                        @error('room_number') <span role="alert" class="block text-xs text-red-700">{{ $message }}</span> @enderror
                    </label>
                    <label for="inventory-type" class="block space-y-1 text-sm font-medium text-stone-800">
                        <span>Room type <span class="font-normal text-stone-500">(optional)</span></span>
                        <input id="inventory-type" wire:model="room_type" type="text" maxlength="80" class="w-full rounded-md border border-stone-300 px-3 py-2 text-stone-900">
                        @error('room_type') <span role="alert" class="block text-xs text-red-700">{{ $message }}</span> @enderror
                    </label>
                </div>
                <label for="inventory-notes" class="block space-y-1 text-sm font-medium text-stone-800">
                    <span>Internal inventory notes <span class="font-normal text-stone-500">(optional)</span></span>
                    <textarea id="inventory-notes" wire:model="notes" rows="2" maxlength="1000" class="w-full rounded-md border border-stone-300 px-3 py-2 text-stone-900"></textarea>
                    @error('notes') <span role="alert" class="block text-xs text-red-700">{{ $message }}</span> @enderror
                </label>
                <div class="flex flex-wrap gap-3">
                    <button type="submit" wire:loading.attr="disabled" wire:target="save" class="min-h-11 rounded-lg bg-[#171513] px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">{{ $editingRoomId ? 'Save edits' : 'Add room' }}</button>
                    @if ($editingRoomId)
                        <button type="button" wire:click="clearForm" class="min-h-11 rounded-lg border border-stone-300 px-4 py-2 text-sm font-semibold text-stone-800">Cancel edit</button>
                    @endif
                </div>
            </form>
        </section>
    @endif

    <section aria-labelledby="room-list-heading" class="rounded-2xl border border-stone-200 bg-white p-5 sm:p-7">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <h2 id="room-list-heading" class="font-serif text-xl text-stone-900">{{ $showArchived ? 'Archived rooms' : 'Active rooms' }}</h2>
                <p class="mt-1 text-sm text-stone-600">{{ $rooms->total() }} {{ Str::plural('room', $rooms->total()) }}</p>
            </div>
            <div class="flex flex-wrap items-end gap-3">
                <label for="inventory-search" class="block space-y-1 text-sm font-medium text-stone-800">
                    <span>Search rooms</span>
                    <input id="inventory-search" wire:model.live.debounce.300ms="search" type="search" maxlength="120" placeholder="Property, room or type" class="w-full rounded-md border border-stone-300 px-3 py-2 text-stone-900">
                </label>
                <label for="inventory-archived" class="flex min-h-11 items-center gap-2 text-sm text-stone-800">
                    <input id="inventory-archived" wire:model.live="showArchived" type="checkbox"> Show archived
                </label>
            </div>
        </div>

        <ul class="mt-4 divide-y divide-stone-200">
            @forelse ($rooms as $room)
                <li wire:key="inventory-room-{{ $room->id }}" class="flex flex-col gap-3 py-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0">
                        <p class="break-words font-semibold text-stone-900">{{ $room->property_name }} · {{ $room->room_number }}</p>
                        @if ($room->room_type || $room->archived_at)
                            <p class="break-words text-sm text-stone-600">{{ $room->room_type }}{{ $room->archived_at ? ($room->room_type ? ' · Archived' : 'Archived') : '' }}</p>
                        @endif
                        @if ($room->notes)
                            <p class="mt-1 whitespace-pre-line break-words text-sm text-stone-700">{{ $room->notes }}</p>
                        @endif
                    </div>
                    <div class="flex shrink-0 flex-wrap gap-2">
                        <button type="button" wire:click="openStays({{ $room->id }})" class="min-h-11 rounded-md border border-stone-300 px-3 py-2 text-sm font-medium text-stone-800">View stays</button>
                        @if ($canManage)
                            @if ($room->archived_at)
                                <button type="button" wire:click="restore({{ $room->id }})" class="min-h-11 rounded-md border border-stone-300 px-3 py-2 text-sm font-medium text-stone-800">Restore</button>
                            @else
                                <button type="button" wire:click="edit({{ $room->id }})" class="min-h-11 rounded-md border border-stone-300 px-3 py-2 text-sm font-medium text-stone-800">Edit</button>
                                <button type="button" wire:click="archive({{ $room->id }})" wire:confirm="Archive this room? Existing stays and booking records will be kept." class="min-h-11 rounded-md border border-stone-300 px-3 py-2 text-sm font-medium text-stone-800">Archive</button>
                            @endif
                        @endif
                    </div>
                </li>
            @empty
                <li class="py-6 text-sm text-stone-600">{{ $search !== '' ? 'No rooms match your search.' : ($showArchived ? 'No archived rooms.' : 'No active rooms.') }}</li>
            @endforelse
        </ul>
        {{ $rooms->links() }}
    </section>

    @if ($roomForStays)
        <section aria-labelledby="room-stays-heading" wire:key="room-stays-{{ $roomForStays->id }}" class="rounded-2xl border border-stone-200 bg-white p-5 sm:p-7">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 id="room-stays-heading" class="break-words font-serif text-xl text-stone-900">Stays: {{ $roomForStays->property_name }} · {{ $roomForStays->room_number }}</h2>
                    <p class="mt-1 text-sm text-stone-600">The checkout date is not occupied. Release a stay to free its nights without removing history.</p>
                </div>
                <button type="button" wire:click="closeStays" class="min-h-11 rounded-md border border-stone-300 px-3 py-2 text-sm font-medium text-stone-800">Close stays</button>
            </div>
            @if ($canManage && ! $roomForStays->archived_at)
                <form wire:submit="assignStay" class="mt-4 grid gap-3 sm:grid-cols-3">
                    <label for="stay-booking-reference" class="block space-y-1 text-sm font-medium text-stone-800">
                        <span>Service booking reference</span>
                        <input id="stay-booking-reference" wire:model="booking_reference" type="text" maxlength="30" required class="w-full rounded-md border border-stone-300 px-3 py-2 text-stone-900">
                        @error('booking_reference') <span role="alert" class="block text-xs text-red-700">{{ $message }}</span> @enderror
                    </label>
                    <label for="stay-check-in" class="block space-y-1 text-sm font-medium text-stone-800">
                        <span>Check-in date</span>
                        <input id="stay-check-in" wire:model="check_in" type="date" required class="w-full rounded-md border border-stone-300 px-3 py-2 text-stone-900">
                        @error('check_in') <span role="alert" class="block text-xs text-red-700">{{ $message }}</span> @enderror
                    </label>
                    <label for="stay-check-out" class="block space-y-1 text-sm font-medium text-stone-800">
                        <span>Checkout date</span>
                        <input id="stay-check-out" wire:model="check_out" type="date" required class="w-full rounded-md border border-stone-300 px-3 py-2 text-stone-900">
                        @error('check_out') <span role="alert" class="block text-xs text-red-700">{{ $message }}</span> @enderror
                    </label>
                    <div class="sm:col-span-3">
                        <button type="submit" wire:loading.attr="disabled" wire:target="assignStay" class="min-h-11 rounded-lg bg-[#171513] px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">Assign stay</button>
                    </div>
                </form>
            @endif
            <ul class="mt-4 divide-y divide-stone-200">
                @forelse ($stays as $stay)
                    <li wire:key="inventory-stay-{{ $stay->id }}" class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <div>
                            <p class="text-sm font-semibold text-stone-900">{{ $stay->booking_reference }}</p>
                            <p class="text-sm text-stone-600">{{ $stay->check_in->toDateString() }} to {{ $stay->check_out->toDateString() }} · {{ $stay->released_at ? 'Released' : 'Assigned' }}</p>
                            <p class="text-xs text-stone-500">Assigned as {{ $stay->property_name }} · {{ $stay->room_number }}</p>
                        </div>
                        @if ($canManage && ! $stay->released_at)
                            <button type="button" wire:click="releaseStay({{ $stay->id }})" wire:confirm="Release these room nights? The service booking will not be cancelled." class="min-h-11 rounded-md border border-stone-300 px-3 py-2 text-sm font-medium text-stone-800">Release stay</button>
                        @endif
                    </li>
                @empty
                    <li class="py-4 text-sm text-stone-600">No stays assigned to this room.</li>
                @endforelse
            </ul>
            {{ $stays->links() }}
        </section>
    @endif
</div>
