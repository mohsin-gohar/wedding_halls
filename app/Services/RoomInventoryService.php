<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\RoomInventory;
use App\Models\RoomStay;
use App\Models\ServiceBooking;
use App\Models\User;
use App\Support\RoomInventoryAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RoomInventoryService
{
    public function forActor(User $actor): Builder
    {
        abort_unless(RoomInventoryAccess::canView($actor), 403);

        return RoomInventory::query()->where('tenant_id', $actor->tenant_id);
    }

    public function save(User $actor, ?int $id, array $input): RoomInventory
    {
        abort_unless(RoomInventoryAccess::canManage($actor), 403);

        $input = array_map(fn ($value) => is_string($value) ? trim($value) : $value, $input);
        $data = Validator::make($input, [
            'property_name' => ['required', 'string', 'max:120'],
            'room_number' => ['required', 'string', 'max:60'],
            'room_type' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ])->validate();

        $propertyKey = mb_strtolower($data['property_name']);
        $roomKey = mb_strtolower($data['room_number']);

        // Normalization can expand Unicode glyphs; validate the values stored
        // in indexed database columns as well as the labels typed by staff.
        Validator::make(['property_name' => $propertyKey, 'room_number' => $roomKey], [
            'property_name' => 'max:120',
            'room_number' => 'max:60',
        ])->validate();

        try {
            return DB::transaction(function () use ($actor, $id, $data, $propertyKey, $roomKey): RoomInventory {
                $room = $id === null
                    ? new RoomInventory
                    : $this->forActor($actor)->lockForUpdate()->findOrFail($id);

                if ($room->archived_at !== null) {
                    throw ValidationException::withMessages(['room_number' => 'Restore this room before editing it.']);
                }

                $unique = Rule::unique('room_inventories', 'room_key')
                    ->where('tenant_id', $actor->tenant_id)
                    ->where('property_key', $propertyKey);

                if ($id !== null) {
                    $unique->ignore($room->id);
                }

                Validator::make(['room_number' => $roomKey], ['room_number' => [$unique]], [
                    'room_number.unique' => 'This property already has that room number. Restore it if it is archived.',
                ])->validate();

                $room->tenant_id = $actor->tenant_id;
                $room->fill([
                    'property_name' => $data['property_name'],
                    'property_key' => $propertyKey,
                    'room_number' => $data['room_number'],
                    'room_key' => $roomKey,
                    'room_type' => ($data['room_type'] ?? '') !== '' ? $data['room_type'] : null,
                    'notes' => ($data['notes'] ?? '') !== '' ? $data['notes'] : null,
                ])->save();

                $this->audit($id === null ? 'CREATED' : 'UPDATED', $room);

                return $room;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'room_number' => 'This property already has that room number. Restore it if it is archived.',
            ]);
        }
    }

    public function archive(User $actor, int $id, bool $archived): void
    {
        abort_unless(RoomInventoryAccess::canManage($actor), 403);

        DB::transaction(function () use ($actor, $id, $archived): void {
            $room = $this->forActor($actor)->lockForUpdate()->findOrFail($id);

            if (($room->archived_at !== null) === $archived) {
                return;
            }

            $room->update(['archived_at' => $archived ? now() : null]);
            $this->audit($archived ? 'ARCHIVED' : 'RESTORED', $room);
        });
    }

    public function assignStay(User $actor, int $roomId, string $bookingReference, string $checkIn, string $checkOut): RoomStay
    {
        abort_unless(RoomInventoryAccess::canManage($actor), 403);

        $data = Validator::make([
            'booking_reference' => trim($bookingReference), 'check_in' => $checkIn, 'check_out' => $checkOut,
        ], [
            'booking_reference' => ['required', 'string', 'max:30'],
            'check_in' => ['required', 'date_format:Y-m-d'],
            'check_out' => ['required', 'date_format:Y-m-d', 'after:check_in'],
        ])->validate();

        return DB::transaction(function () use ($actor, $roomId, $data): RoomStay {
            // Every assignment and release locks this same inventory row so
            // two staff members cannot assign overlapping nights concurrently.
            $room = $this->forActor($actor)->lockForUpdate()->findOrFail($roomId);

            if ($room->archived_at !== null) {
                throw ValidationException::withMessages(['check_in' => 'This room is archived. Restore it before assigning a stay.']);
            }

            $booking = ServiceBooking::query()->where('tenant_id', $actor->tenant_id)
                ->where('booking_reference', $data['booking_reference'])
                ->whereIn('status', ['ACCEPTED', 'CONFIRMED', 'IN_PROGRESS'])
                ->lockForUpdate()->first();

            if (! $booking) {
                throw ValidationException::withMessages(['booking_reference' => 'Use an accepted or confirmed booking from your business.']);
            }

            if ($room->stays()->whereNull('released_at')
                ->whereDate('check_in', '<', $data['check_out'])
                ->whereDate('check_out', '>', $data['check_in'])
                ->lockForUpdate()->first(['id']) !== null) {
                throw ValidationException::withMessages(['check_in' => 'This room is already assigned during part of that stay.']);
            }

            $stay = $room->stays()->create([
                'service_booking_id' => $booking->id,
                'booking_reference' => $booking->booking_reference,
                'property_name' => $room->property_name,
                'room_number' => $room->room_number,
                'check_in' => $data['check_in'],
                'check_out' => $data['check_out'],
            ]);
            $this->auditStay('ASSIGNED', $room, $stay);

            return $stay;
        }, 3);
    }

    public function releaseStay(User $actor, int $roomId, int $stayId): void
    {
        abort_unless(RoomInventoryAccess::canManage($actor), 403);

        DB::transaction(function () use ($actor, $roomId, $stayId): void {
            $room = $this->forActor($actor)->lockForUpdate()->findOrFail($roomId);
            $stay = $room->stays()->lockForUpdate()->findOrFail($stayId);

            if ($stay->released_at !== null) {
                return;
            }

            $stay->update(['released_at' => now()]);
            $this->auditStay('RELEASED', $room, $stay);
        }, 3);
    }

    private function auditStay(string $action, RoomInventory $room, RoomStay $stay): void
    {
        AuditLog::log('ROOM_STAY_'.$action, 'Room stay '.strtolower($action).'.', $room->tenant_id, 'RoomStay', (string) $stay->id);
    }

    private function audit(string $action, RoomInventory $room): void
    {
        AuditLog::log(
            'ROOM_INVENTORY_'.$action,
            'Room inventory record '.strtolower($action).'.',
            $room->tenant_id,
            'RoomInventory',
            (string) $room->id
        );
    }
}
