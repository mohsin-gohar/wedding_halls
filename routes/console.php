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
Schedule::command('backup:database --encrypt')->dailyAt('02:00')->onOneServer();
