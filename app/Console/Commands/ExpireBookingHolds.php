<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Services\BookingHoldExpiry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ExpireBookingHolds extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'bookings:expire-holds';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Cancel HOLD bookings whose configured hold_expires_at has passed. Holds without an expiry are left unchanged.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $expiredCount = 0;

        Booking::query()
            ->where('status', 'HOLD')
            ->whereNotNull('hold_expires_at')
            ->where('hold_expires_at', '<=', now())
            ->select('id')
            ->chunkById(100, function ($bookings) use (&$expiredCount): void {
                foreach ($bookings as $candidate) {
                    $cancelled = DB::transaction(function () use ($candidate): bool {
                        // Re-check eligibility after acquiring the row lock. A
                        // second scheduler worker must not duplicate the audit.
                        $booking = Booking::query()
                            ->whereKey($candidate->getKey())
                            ->lockForUpdate()
                            ->first();

                        return $booking && BookingHoldExpiry::cancelLocked($booking);
                    });

                    if ($cancelled) {
                        $expiredCount++;
                    }
                }
            }, 'id');

        $this->info('Expired holds cancelled: '.$expiredCount);

        return self::SUCCESS;
    }
}
