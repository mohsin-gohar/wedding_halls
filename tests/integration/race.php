<?php

use App\Exceptions\SlotAlreadyBookedException;
use App\Models\Booking;
use App\Models\Hall;
use App\Models\Payment;
use App\Models\User;
use App\Services\BookingService;
use App\Services\PaymentService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing') || DB::connection()->getDatabaseName() !== 'riwaj_grand_test') {
    throw new RuntimeException('Only run against the disposable CI database.');
}

$staff = User::where('email', 'owner@riwajgrand.com')->firstOrFail();
$hall = Hall::where('tenant_id', $staff->tenant_id)->where('is_active', true)->orderBy('id')->firstOrFail();
$date = today()->addDays(450)->toDateString();
$matching = Booking::where('hall_id', $hall->id)->whereDate('event_date', $date)->where('status', 'CONFIRMED');

if ($argv[1] === 'verify') {
    $booking = $matching->sole();
    $payments = Payment::where('booking_id', $booking->id)->where('transaction_reference', 'QA-RETRY-001');
    if ($payments->count() !== 1 || (float) $booking->advance_paid !== 1000.0
        || (float) $booking->balance_due !== (float) $booking->grand_total - 1000.0) {
        throw new RuntimeException('Duplicate or inconsistent cash posting.');
    }

    echo "One reservation and one reconciled payment.\n";

    exit(0);
}

$barrier = $argv[2];
touch($barrier.'/'.$argv[3]);
$deadline = microtime(true) + 20;
while (! is_file($barrier.'/a') || ! is_file($barrier.'/b')) {
    if (microtime(true) > $deadline) {
        throw new RuntimeException('Second worker missing.');
    }
    usleep(10000);
}

if ($argv[1] === 'reserve') {
    try {
        app(BookingService::class)->createReservation([
            'hall_id' => $hall->id,
            'event_date' => $date,
            'slot_type' => $argv[3] === 'a' ? 'FULL_DAY' : 'EVENING',
            'customer_name' => 'Concurrency check',
            'customer_phone' => '03001234567',
            'guest_count' => 200,
            'per_head_rate' => 1500,
            'advance_paid' => 0,
        ]);
        echo "reserved\n";
    } catch (SlotAlreadyBookedException $e) {
        echo "conflict\n";
    }
} else {
    app(PaymentService::class)->recordCashPayment($matching->sole(), 1000, 'TOKEN_ADVANCE', $staff, 'QA-RETRY-001');
}
