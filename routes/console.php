<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Shared hosting disables child processes (proc_open). Keep the same
// commands and cadence, but invoke them inside the scheduler PHP process.
// Both commands re-check state under database row locks, so overlapping
// scheduler workers cannot apply the same transition or audit it twice.
Schedule::call(function (): void {
    if (Artisan::call('subscriptions:check-expiry') !== 0) {
        throw new RuntimeException('Scheduled subscriptions:check-expiry failed.');
    }
})->name('subscriptions:check-expiry')->daily();

Schedule::call(function (): void {
    if (Artisan::call('bookings:expire-holds') !== 0) {
        throw new RuntimeException('Scheduled bookings:expire-holds failed.');
    }
})->name('bookings:expire-holds')->hourly();

// Retry within the day when the exact due minute was missed. Run in the
// scheduler process so shared hosting's child-process restrictions do not
// prevent the export; the command serializes attempts and verifies the archive.
Schedule::call(function (): void {
    if (Artisan::call('backup:ensure-daily') !== 0) {
        throw new RuntimeException('Scheduled encrypted database backup failed.');
    }
})->name('encrypted-database-backup')->everyFifteenMinutes();
