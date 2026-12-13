<?php

namespace App\Services;

use App\Models\Tenant;
use App\Models\VendorAvailability;
use Carbon\Carbon;

/**
 * Vendor availability resolution.
 *
 * Precedence per vendor and date:
 *   1. explicit date override rows (any `is_available=false` blocks the date);
 *   2. weekly rule for that weekday (any `is_available=false` blocks it);
 *   3. no configuration → available.
 *
 * Conflicting duplicate rows fail closed (a single block wins). Slot-level
 * double-booking is still prevented at booking time by `assertSlotFree()`.
 */
class VendorAvailabilityService
{
    /** @return array<int, string> tenant ids blocked on the date */
    public function blockedVendorIds(string $date): array
    {
        try {
            $parsed = Carbon::parse($date)->startOfDay();
        } catch (\Throwable) {
            return [];
        }

        $dayOfWeek = (int) $parsed->dayOfWeek; // 0=Sun … 6=Sat

        $rows = VendorAvailability::query()
            ->where(function ($query) use ($parsed, $dayOfWeek): void {
                $query->whereDate('date', $parsed->toDateString())
                    ->orWhere(function ($weekly) use ($dayOfWeek): void {
                        $weekly->whereNull('date')->where('day_of_week', $dayOfWeek);
                    });
            })
            ->get(['tenant_id', 'date', 'is_available']);

        $blocked = [];

        foreach ($rows->groupBy('tenant_id') as $tenantId => $tenantRows) {
            $explicit = $tenantRows->whereNotNull('date');

            if ($explicit->isNotEmpty()) {
                if ($explicit->contains(fn ($row) => ! $row->is_available)) {
                    $blocked[] = (string) $tenantId;
                }

                continue;
            }

            if ($tenantRows->contains(fn ($row) => ! $row->is_available)) {
                $blocked[] = (string) $tenantId;
            }
        }

        return array_values(array_unique($blocked));
    }

    public function isAvailable(Tenant $tenant, string $date): bool
    {
        return ! in_array((string) $tenant->id, $this->blockedVendorIds($date), true);
    }

    /** Set the weekly rule for one weekday (0=Sun … 6=Sat). */
    public function setWeeklyDay(Tenant $tenant, int $dayOfWeek, bool $available, ?string $startTime = null, ?string $endTime = null): void
    {
        if ($dayOfWeek < 0 || $dayOfWeek > 6) {
            throw new \InvalidArgumentException('Invalid weekday.');
        }

        $query = VendorAvailability::query()
            ->where('tenant_id', $tenant->id)
            ->whereNull('date')
            ->where('day_of_week', $dayOfWeek);

        if ($query->exists()) {
            $query->update([
                'is_available' => $available,
                'start_time' => $startTime,
                'end_time' => $endTime,
                'updated_at' => now(),
            ]);

            return;
        }

        VendorAvailability::create([
            'tenant_id' => $tenant->id,
            'day_of_week' => $dayOfWeek,
            'date' => null,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'is_available' => $available,
        ]);
    }

    /** Block a specific date (override). */
    public function blockDate(Tenant $tenant, string $date, ?string $note = null): void
    {
        $parsed = Carbon::parse($date)->toDateString();

        $existing = VendorAvailability::query()
            ->where('tenant_id', $tenant->id)
            ->whereDate('date', $parsed)
            ->first();

        if ($existing) {
            $existing->update(['is_available' => false, 'note' => $note]);

            return;
        }

        VendorAvailability::create([
            'tenant_id' => $tenant->id,
            'date' => $parsed,
            'is_available' => false,
            'note' => $note,
        ]);
    }

    /** Remove a date override (weekly rule applies again). */
    public function unblockDate(Tenant $tenant, string $date): void
    {
        $parsed = Carbon::parse($date)->toDateString();

        VendorAvailability::query()
            ->where('tenant_id', $tenant->id)
            ->whereDate('date', $parsed)
            ->delete();
    }
}
