<?php
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Hall;
use App\Models\Venue;
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$json = json_encode([
  'bookingA' => Booking::where('booking_reference','VC-BK-202610-001')->value('id'),
  'bookingB' => Booking::where('booking_reference','QA-TB-BK-0001')->value('id'),
  'paymentA' => Payment::where('receipt_no','WH-RCP-20261009-0001-A9F2')->value('id'),
  'paymentB' => Payment::where('receipt_no','QA-TB-RCP-0001')->value('id'),
  'hallA' => Hall::where('name','The Royal Ballroom')->value('slug'),
  'venueA' => Venue::where('name','Riwaj Grand Marquee Complex')->value('slug'),
], JSON_PRETTY_PRINT);
file_put_contents(getenv('LOCALAPPDATA').'\\Temp\\opencode\\qa_ids.json', $json);
echo $json;
