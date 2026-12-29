<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Booking;

final class BookingHoldExpiry
{
    /** Called inside the hall transaction before checking conflicts. */
    public static function forDay(string $hallId, string $date): void
    {
        $holds = Booking::query()
            ->where('hall_id', $hallId)
            ->whereDate('event_date', $date)
            ->where('status', 'HOLD')
            ->where('hold_expires_at', '<=', now())
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($holds as $hold) {
            self::cancelLocked($hold);
        }
    }

    /** The caller holds a transaction and a row lock. */
    public static function cancelLocked(Booking $booking): bool
    {
        if ($booking->status !== 'HOLD' || ! $booking->hold_expires_at || $booking->hold_expires_at->isFuture()) {
            return false;
        }

        $stamp = $booking->hold_expires_at->toDateTimeString();
        $booking->update([
            'status' => 'CANCELLED',
            'notes' => trim(
                ($booking->notes ? $booking->notes."\n" : '')
                .'Hold expired automatically at '.$stamp.'.'
            ),
        ]);

        AuditLog::log(
            'BOOKING_HOLD_EXPIRED',
            "Hold {$booking->booking_reference} for {$booking->customer_name} on "
                .($booking->event_date?->toDateString() ?? 'unknown date')
                ." {$booking->slot_type} expired and was cancelled.",
            $booking->tenant_id,
            'Booking',
            (string) $booking->id
        );

        return true;
    }
}
