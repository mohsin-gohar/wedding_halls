<?php

namespace App\Livewire;

use App\Models\User;
use App\Services\RoomInventoryService;
use App\Support\RoomInventoryAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app', ['title' => 'Room Inventory — Vendor ERP'])]
class VendorRoomInventory extends Component
{
    use WithPagination;

    #[Locked]
    public ?int $editingRoomId = null;

    #[Locked]
    public ?int $staysRoomId = null;

    public string $booking_reference = '';

    public string $check_in = '';

    public string $check_out = '';

    public string $property_name = '';

    public string $room_number = '';

    public string $room_type = '';

    public string $notes = '';

    public string $search = '';

    public bool $showArchived = false;

    public ?string $feedback = null;

    public function mount(): void
    {
        $this->actor();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedShowArchived(): void
    {
        $this->resetPage();
    }

    public function edit(int $id, RoomInventoryService $service): void
    {
        $actor = $this->actor();
        abort_unless(RoomInventoryAccess::canManage($actor), 403);

        $room = $service->forActor($actor)->whereNull('archived_at')->findOrFail($id);

        $this->resetValidation();
        $this->editingRoomId = $room->id;
        $this->property_name = $room->property_name;
        $this->room_number = $room->room_number;
        $this->room_type = $room->room_type ?? '';
        $this->notes = $room->notes ?? '';
        $this->feedback = null;
    }

    public function save(RoomInventoryService $service): void
    {
        $service->save($this->actor(), $this->editingRoomId, [
            'property_name' => $this->property_name,
            'room_number' => $this->room_number,
            'room_type' => $this->room_type,
            'notes' => $this->notes,
        ]);

        $this->clearForm();
        $this->feedback = 'Room saved.';
        $this->resetPage();
    }

    public function archive(int $id, RoomInventoryService $service): void
    {
        $service->archive($this->actor(), $id, true);

        if ($this->editingRoomId === $id) {
            $this->clearForm();
        }

        $this->feedback = 'Room archived. Booking records were not changed.';
        $this->resetPage();
    }

    public function restore(int $id, RoomInventoryService $service): void
    {
        $service->archive($this->actor(), $id, false);
        $this->feedback = 'Room restored.';
        $this->resetPage();
    }

    public function openStays(int $id, RoomInventoryService $service): void
    {
        $this->staysRoomId = $service->forActor($this->actor())->findOrFail($id)->id;

        $this->reset('booking_reference', 'check_in', 'check_out', 'feedback');
        $this->resetValidation();
        $this->resetPage('staysPage');
    }

    public function closeStays(): void
    {
        $this->reset('staysRoomId', 'booking_reference', 'check_in', 'check_out');
        $this->resetValidation();
    }

    public function assignStay(RoomInventoryService $service): void
    {
        abort_if($this->staysRoomId === null, 404);
        $service->assignStay($this->actor(), $this->staysRoomId, $this->booking_reference, $this->check_in, $this->check_out);

        $this->reset('booking_reference', 'check_in', 'check_out');
        $this->resetValidation();
        $this->feedback = 'Stay assigned without changing the booking terms.';
        $this->resetPage('staysPage');
    }

    public function releaseStay(int $id, RoomInventoryService $service): void
    {
        abort_if($this->staysRoomId === null, 404);
        $service->releaseStay($this->actor(), $this->staysRoomId, $id);

        $this->feedback = 'Stay released; its history was retained.';
    }

    public function clearForm(): void
    {
        $this->reset('editingRoomId', 'property_name', 'room_number', 'room_type', 'notes', 'feedback');
        $this->resetValidation();
    }

    public function render(): View
    {
        $actor = $this->actor();
        $service = app(RoomInventoryService::class);
        $query = $service->forActor($actor);

        if ($this->showArchived) {
            $query->whereNotNull('archived_at');
        } else {
            $query->whereNull('archived_at');
        }

        $search = trim(mb_substr($this->search, 0, 120));

        if ($search !== '') {
            $query->where(fn ($rooms) => $rooms->where('property_name', 'like', "%{$search}%")
                ->orWhere('room_number', 'like', "%{$search}%")
                ->orWhere('room_type', 'like', "%{$search}%"));
        }

        $roomForStays = $this->staysRoomId === null ? null : $service->forActor($actor)->findOrFail($this->staysRoomId);

        return view('livewire.vendor-room-inventory', [
            'roomForStays' => $roomForStays,
            'stays' => $roomForStays?->stays()->orderByDesc('check_in')->orderByDesc('id')->paginate(10, ['*'], 'staysPage'),
            'rooms' => $query->orderBy('property_key')->orderBy('room_key')->orderBy('id')->paginate(20),
            'canManage' => RoomInventoryAccess::canManage($actor),
        ]);
    }

    private function actor(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User && RoomInventoryAccess::canView($user), 403);

        return $user;
    }
}
