<?php

use App\Console\Commands\CheckSubscriptionExpiry;
use App\Console\Commands\ExpireBookingHolds;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command(CheckSubscriptionExpiry::class)->daily();
Schedule::command(ExpireBookingHolds::class)->hourly();
// Retry within the day when the exact due minute was missed. Run in the
// scheduler process so shared hosting's child-process restrictions do not
// prevent the export; the command serializes attempts and verifies the archive.
Schedule::call(function (): void {
    if (Artisan::call('backup:ensure-daily') !== 0) {
        throw new RuntimeException('Scheduled encrypted database backup failed.');
    }
})->name('encrypted-database-backup')->everyFifteenMinutes();
