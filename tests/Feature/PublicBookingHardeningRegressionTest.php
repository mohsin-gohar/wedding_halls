<?php

namespace Tests\Feature;

use App\Events\BookingCreatedEvent;
use App\Livewire\HallChat;
use App\Livewire\PublicVenues;
use App\Livewire\WalkInBookingModal;
use App\Models\Booking;
use App\Models\Hall;
use App\Models\HallChatMessage;
use App\Models\KitchenKot;
use App\Models\Package;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Venue;
use App\Services\BookingService;
use App\Services\HallAvailabilityService;
use App\Services\KitchenOrderService;
use App\Support\ShiftWindows;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class PublicBookingHardeningRegressionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: Tenant, 1: Venue, 2: Hall}
     */
    private function approvedVenue(string $suffix = ''): array
    {
        $tenant = Tenant::create([
            'name' => 'Approved Hardening Tenant '.$suffix,
            'slug' => 'approved-hardening-'.$suffix,
            'email' => 'approved-'.$suffix.'@riwajgrand.com',
            'city' => 'Lahore',
            'verification_status' => Tenant::VERIFICATION_STATUS_APPROVED,
            'is_active' => true,
            'marketplace_visible' => true,
        ]);

        $venue = Venue::create([
            'tenant_id' => $tenant->id,
            'name' => 'Hardening Complex '.$suffix,
            'slug' => 'hardening-complex-'.$suffix,
            'city' => 'Lahore',
            'is_active' => true,
        ]);

        $hall = Hall::create([
            'tenant_id' => $tenant->id,
            'venue_id' => $venue->id,
            'name' => 'Hardening Hall '.$suffix,
            'min_capacity' => 100,
            'max_capacity' => 500,
            'base_rent' => 150000,
            'listing_status' => Hall::LISTING_STATUS_LISTED,
            'is_active' => true,
        ]);

        return [$tenant, $venue, $hall];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function bookingPayload(Hall $hall, string $date, array $overrides = []): array
    {
        return array_merge([
            'tenant_id' => $hall->tenant_id,
            'hall_id' => $hall->id,
            'customer_name' => 'Regression Guest',
            'customer_phone' => '+92 300 5550000',
            'customer_email' => 'guest@example.pk',
            'event_type' => 'Barat',
            'event_date' => $date,
            'slot_type' => 'AFTERNOON',
            'guest_count' => 200,
            'per_head_rate' => 2000,
            'hall_rent' => (float) $hall->base_rent,
            'grand_total' => 550000,
            'advance_paid' => 0,
            'status' => 'CONFIRMED',
        ], $overrides);
    }

    public function test_public_hall_scope_hides_withdrawn_and_unapproved_listings(): void
    {
        [$tenant, $venue, $visible] = $this->approvedVenue('visible');

        $withdrawn = Hall::create([
            'tenant_id' => $tenant->id,
            'venue_id' => $venue->id,
            'name' => 'Withdrawn Hardening Hall',
            'min_capacity' => 100,
            'max_capacity' => 500,
            'base_rent' => 100000,
            'listing_status' => 'WITHDRAWN',
            'is_active' => true,
        ]);

        $pendingTenant = Tenant::create([
            'name' => 'Pending Hardening Tenant',
            'slug' => 'pending-hardening',
            'email' => 'pending@riwajgrand.com',
            'city' => 'Lahore',
            'verification_status' => 'PENDING',
            'is_active' => true,
            'marketplace_visible' => true,
        ]);
        $pendingVenue = Venue::create([
            'tenant_id' => $pendingTenant->id,
            'name' => 'Pending Hardening Complex',
            'slug' => 'pending-hardening-complex',
            'city' => 'Lahore',
            'is_active' => true,
        ]);
        $pendingHall = Hall::create([
            'tenant_id' => $pendingTenant->id,
            'venue_id' => $pendingVenue->id,
            'name' => 'Pending Tenant Hardening Hall',
            'min_capacity' => 100,
            'max_capacity' => 500,
            'base_rent' => 100000,
            'listing_status' => Hall::LISTING_STATUS_LISTED,
            'is_active' => true,
        ]);

        $this->assertTrue(Hall::publicVisible()->whereKey($visible->id)->exists());
        $this->assertFalse(Hall::publicVisible()->whereKey($withdrawn->id)->exists());
        $this->assertFalse(Hall::publicVisible()->whereKey($pendingHall->id)->exists());
        $this->assertFalse(Tenant::marketplaceVisible()->whereKey($pendingTenant->id)->exists());

        Livewire::test(PublicVenues::class)
            ->assertSee($visible->name)
            ->assertDontSee($withdrawn->name)
            ->assertDontSee($pendingHall->name);
    }

    public function test_availability_display_and_booking_check_share_overlap_rules(): void
    {
        [$tenant, , $hall] = $this->approvedVenue('overlap');
        $tenant->update([
            'shift_windows' => [
                'AFTERNOON' => ['start' => '12:00', 'end' => '16:00'],
                'EVENING' => ['start' => '15:30', 'end' => '22:00'],
                'NIGHT' => ['start' => '22:00', 'end' => '02:00'],
                'FULL_DAY' => ['start' => '12:00', 'end' => '02:00'],
            ],
            'shift_buffer_minutes' => 0,
        ]);
        $date = Carbon::tomorrow()->toDateString();

        Booking::create($this->bookingPayload($hall, $date, [
            'slot_type' => 'AFTERNOON',
            'status' => 'CONFIRMED',
        ]));

        $availability = app(HallAvailabilityService::class);

        $this->assertFalse($availability->isSlotAvailable($hall->id, $date, 'EVENING'));
        $this->assertFalse(app(BookingService::class)->checkSlotAvailability($hall->id, $date, 'EVENING'));
        $this->assertTrue($availability->isSlotAvailable($hall->id, $date, 'NIGHT'));
        $this->assertSame(
            '12:00 PM - 4:00 PM',
            ShiftWindows::labelForSlot($tenant->shift_windows, 'AFTERNOON')
        );
    }

    public function test_public_grid_matches_booking_check_with_nonzero_buffer_and_full_day(): void
    {
        [$tenant, , $hall] = $this->approvedVenue('buffer');
        $tenant->update([
            'shift_windows' => [
                'AFTERNOON' => ['start' => '12:00', 'end' => '16:00'],
                'EVENING' => ['start' => '16:30', 'end' => '22:00'],
                'NIGHT' => ['start' => '22:00', 'end' => '02:00'],
                'FULL_DAY' => ['start' => '12:00', 'end' => '02:00'],
            ],
            'shift_buffer_minutes' => 60,
        ]);

        $bufferDate = Carbon::tomorrow()->toDateString();
        $bufferBooking = Booking::create($this->bookingPayload($hall, $bufferDate, [
            'slot_type' => 'AFTERNOON',
            'status' => 'CONFIRMED',
        ]));

        $this->assertSame(60, (int) $tenant->fresh()->shift_buffer_minutes);
        $this->assertSame('CONFIRMED', Booking::whereKey($bufferBooking->id)->value('status'));
        $freshHall = $hall->fresh()->load('tenant');
        $this->assertTrue(ShiftWindows::conflicts(
            ShiftWindows::normalize($freshHall->tenant->shift_windows),
            'EVENING',
            'AFTERNOON',
            (int) $freshHall->tenant->shift_buffer_minutes
        ));

        $availability = app(HallAvailabilityService::class);
        $bookingService = app(BookingService::class);
        $blocked = $availability->blockedSlotsForHall($hall, $bufferDate);

        $this->assertArrayHasKey('EVENING', $blocked);
        $this->assertFalse($bookingService->checkSlotAvailability($hall->id, $bufferDate, 'EVENING'));

        $fullDayDate = Carbon::tomorrow()->addDay()->toDateString();
        Booking::create($this->bookingPayload($hall, $fullDayDate, [
            'slot_type' => 'FULL_DAY',
            'status' => 'CONFIRMED',
        ]));

        $fullDayBlocked = $availability->blockedSlotsForHall($hall, $fullDayDate);
        foreach (ShiftWindows::BOOKABLE_KEYS as $slot) {
            $this->assertArrayHasKey($slot, $fullDayBlocked);
            $this->assertFalse($bookingService->checkSlotAvailability($hall->id, $fullDayDate, $slot));
        }
    }

    public function test_calendar_actions_and_hours_match_selected_hall_and_server_availability(): void
    {
        [$tenantA, , $hallA] = $this->approvedVenue('calendar-a');
        [$tenantB, , $hallB] = $this->approvedVenue('calendar-b');
        $tenantA->update([
            'shift_windows' => [
                'AFTERNOON' => ['start' => '12:00', 'end' => '16:00'],
                'EVENING' => ['start' => '16:30', 'end' => '22:00'],
                'NIGHT' => ['start' => '22:00', 'end' => '02:00'],
                'FULL_DAY' => ['start' => '12:00', 'end' => '02:00'],
            ],
            'shift_buffer_minutes' => 60,
        ]);
        $tenantB->update([
            'shift_windows' => [
                'AFTERNOON' => ['start' => '11:00', 'end' => '15:00'],
                'EVENING' => ['start' => '17:00', 'end' => '21:00'],
                'NIGHT' => ['start' => '22:00', 'end' => '02:00'],
                'FULL_DAY' => ['start' => '11:00', 'end' => '02:00'],
            ],
        ]);

        $date = Carbon::tomorrow()->toDateString();
        Booking::create($this->bookingPayload($hallA, $date, ['status' => 'HOLD']));

        $calendar = Livewire::test(PublicVenues::class)
            ->call('selectCalendarDate', $date)
            ->assertSet('calendarHallId', null)
            ->assertSee('Hours vary by hall')
            ->assertSee('Choose a hall')
            ->assertSeeHtml('href="#hall-selector"');

        $calendar->set('calendarHallId', $hallA->id)
            ->assertSee('4:30 PM - 10:00 PM')
            ->assertSee('Unavailable')
            ->assertSee('Choose another date')
            ->assertSeeHtml('href="#availability-calendar-days"')
            ->assertViewHas('selectedDayDetails', fn (array $details): bool => $details['evening']['isBooked'])
            ->call('triggerBooking', 'EVENING', false)
            ->assertDispatched('luxury-alert', fn (string $event, array $params): bool => ($params['title'] ?? null) === 'Shift Unavailable')
            ->assertNotDispatched('openWalkInModal');

        $calendar->set('calendarHallId', $hallB->id)
            ->assertSee('5:00 PM - 9:00 PM')
            ->assertSeeHtml("wire:click=\"triggerBooking('EVENING', false)\"")
            ->call('triggerBooking', 'EVENING', false)
            ->assertDispatched('openWalkInModal', fn (string $event, array $params): bool => ($params[0]['hall_id'] ?? null) === $hallB->id);

        $this->assertSame(1, Booking::count());
    }

    public function test_inquiry_has_no_kot_or_booking_event_while_confirmed_does(): void
    {
        config(['platform.kitchen_module_enabled' => true]);
        Event::fake([BookingCreatedEvent::class]);

        [, , $hall] = $this->approvedVenue('kot');
        $service = app(BookingService::class);
        $kitchen = app(KitchenOrderService::class);

        $inquiry = $service->createReservation($this->bookingPayload($hall, Carbon::tomorrow()->toDateString(), [
            'status' => 'INQUIRY',
            'pipeline_stage' => 'NEW_INQUIRY',
        ]));
        $this->assertFalse($kitchen->hasKotForBooking($inquiry));
        Event::assertNotDispatched(BookingCreatedEvent::class);

        $hold = $service->createReservation($this->bookingPayload($hall, Carbon::tomorrow()->addDay()->toDateString(), [
            'slot_type' => 'EVENING',
            'status' => 'HOLD',
        ]));
        $this->assertFalse($kitchen->hasKotForBooking($hold));
        Event::assertDispatchedTimes(BookingCreatedEvent::class, 1);

        $confirmed = $service->createReservation($this->bookingPayload($hall, Carbon::tomorrow()->addDays(2)->toDateString(), [
            'slot_type' => 'NIGHT',
            'status' => 'CONFIRMED',
        ]));
        $this->assertTrue($kitchen->hasKotForBooking($confirmed));
        Event::assertDispatchedTimes(BookingCreatedEvent::class, 2);

        $kot = KitchenKot::where('booking_id', $confirmed->id)->firstOrFail();
        $kot->update(['preparation_status' => KitchenKot::STATUS_PREPARING]);
        $kitchen->generateKotForConfirmedBooking($confirmed->fresh());

        $this->assertSame(KitchenKot::STATUS_PREPARING, $kot->fresh()->preparation_status);
    }

    public function test_front_desk_walk_in_without_cash_creates_confirmed_booking_without_payment(): void
    {
        [$tenant, , $hall] = $this->approvedVenue('floor');

        // Walk-in confirmed bookings are a front-desk capability; floor staff
        // are operational viewers under the least-privilege permission matrix.
        $staff = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Front Desk Member',
            'email' => 'frontdesk-'.$tenant->id.'@riwajgrand.com',
            'phone' => '+92 300 8880000',
            'role' => 'ROLE_FRONT_DESK',
            'password' => Hash::make('password123'),
        ]);

        $this->actingAs($staff);

        $component = Livewire::test(WalkInBookingModal::class)
            ->assertSet('advance_paid', 0.00)
            ->call('openModalWithData', ['hall_id' => $hall->id])
            ->assertSet('advance_paid', 0.00)
            ->set('event_date', Carbon::tomorrow()->toDateString())
            ->set('slot_type', 'EVENING')
            ->set('customer_name', 'Walk In Host')
            ->set('customer_phone', '03001234567')
            ->set('guest_count', 250)
            ->call('goToStep', 4)
            ->assertSee('Leave at zero if no cash has been received.')
            ->call('confirmBooking')
            ->assertHasNoErrors()
            ->assertSet('step', 5)
            ->assertDontSee('Print Receipt');

        $booking = $component->get('createdBooking')->fresh();
        $this->assertSame('CONFIRMED', $booking->status);
        $this->assertSame(0.0, (float) $booking->advance_paid);
        $this->assertSame((float) $booking->grand_total, (float) $booking->balance_due);
        $this->assertSame(0, $booking->payments()->count());
    }

    public function test_front_desk_new_draft_clears_prior_customer_and_cash(): void
    {
        [$tenant, , $hall] = $this->approvedVenue('cash');
        $staff = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'ROLE_FRONT_DESK',
            'status' => 'ACTIVE',
        ]);

        $package = Package::create([
            'tenant_id' => $tenant->id,
            'name' => 'Synthetic Package',
            'per_head_price' => 2200,
            'min_guests' => 100,
            'menu_items_json' => ['Rice'],
            'is_active' => true,
        ]);

        $component = Livewire::actingAs($staff)
            ->test(WalkInBookingModal::class)
            ->call('openModalWithData', [
                'hall_id' => $hall->id,
                'event_date' => Carbon::tomorrow()->toDateString(),
                'slot_type' => 'AFTERNOON',
                'package_id' => $package->id,
            ])
            ->assertSet('package_id', $package->id)
            ->assertSet('per_head_rate', 2200.00)
            ->assertSet('slot_type', 'AFTERNOON')
            ->set('customer_name', 'Synthetic Cash Guest')
            ->set('customer_phone', '03001234567')
            ->set('customer_email', 'first-guest@example.test')
            ->set('customer_cnic', '00000-0000000-0')
            ->set('event_type', 'Mehndi')
            ->set('notes', 'Synthetic first guest only')
            ->set('guest_count', 200)
            ->set('discount_amount', 500.00)
            ->call('toggleAddon', 'valet')
            ->call('goToStep', 4)
            ->call('goToStep', 3)
            ->assertSet('customer_email', 'first-guest@example.test')
            ->assertSet('selected_addons', ['valet'])
            ->assertSet('discount_amount', 500.00)
            ->call('goToStep', 4)
            ->set('advance_paid', 12500.50)
            ->set('transaction_reference', 'SYNTH-CASH-1')
            ->call('confirmBooking')
            ->assertHasNoErrors()
            ->assertSet('step', 5)
            ->assertSee('Print Receipt');

        $first = $component->get('createdBooking')->fresh();
        $this->assertSame('first-guest@example.test', $first->customer_email);
        $this->assertSame('00000-0000000-0', $first->customer_cnic);
        $this->assertSame('Synthetic first guest only', $first->notes);
        $this->assertSame($package->id, $first->package_id);
        $this->assertSame(['valet'], $first->addons_json);
        $this->assertSame(500.00, (float) $first->discount_amount);
        $this->assertSame(12500.50, (float) $first->advance_paid);
        $this->assertSame(round((float) $first->grand_total - 12500.50, 2), (float) $first->balance_due);
        $this->assertSame(1, $first->payments()->count());
        $payment = $first->payments()->firstOrFail();
        $this->assertSame(12500.50, (float) $payment->amount);
        $this->assertSame('TOKEN_ADVANCE', $payment->payment_type);
        $this->assertSame('CASH', $payment->payment_method);
        $this->assertSame('SYNTH-CASH-1', $payment->transaction_reference);
        $this->assertSame($staff->id, $payment->received_by_user_id);
        $this->assertNotEmpty($payment->receipt_no);

        $nextDate = Carbon::tomorrow()->addDay()->toDateString();
        $component->call('closeModal')
            ->assertSet('advance_paid', 0.00)
            ->assertSet('transaction_reference', null)
            ->assertSet('customer_name', '')
            ->assertSet('customer_phone', '')
            ->assertSet('customer_email', '')
            ->assertSet('customer_cnic', '')
            ->assertSet('notes', null)
            ->call('openModalWithData', ['hall_id' => $hall->id, 'event_date' => $nextDate, 'package_id' => $package->id])
            // Deliberate returning-customer lookup is still supported.
            ->set('customer_phone', '03001234567')
            ->call('lookupClient')
            ->assertSet('clientFound', true)
            ->assertSet('customer_email', 'first-guest@example.test')
            ->set('notes', 'Abandoned draft only')
            ->set('discount_amount', 111.00)
            ->call('toggleAddon', 'sparklers')
            ->set('advance_paid', 500.00)
            ->set('transaction_reference', 'ABANDONED')
            // A fresh launch on the same mounted screen must not reuse
            // this draft, even when the close action was not called.
            ->call('openModalWithData', ['hall_id' => $hall->id, 'event_date' => $nextDate, 'slot_type' => 'NIGHT'])
            ->assertSet('hall_id', $hall->id)
            ->assertSet('event_date', $nextDate)
            ->assertSet('slot_type', 'NIGHT')
            ->assertSet('event_type', 'Barat')
            ->assertSet('guest_count', 250)
            ->assertSet('customer_name', '')
            ->assertSet('customer_phone', '')
            ->assertSet('customer_email', '')
            ->assertSet('customer_cnic', '')
            ->assertSet('clientFound', false)
            ->assertSet('notes', null)
            ->assertSet('package_id', null)
            ->assertSet('selected_addons', [])
            ->assertSet('addons_total', 0.00)
            ->assertSet('discount_amount', 0.00)
            ->assertSet('advance_paid', 0.00)
            ->assertSet('transaction_reference', null)
            ->set('customer_name', 'Synthetic No Cash Guest')
            ->set('customer_phone', '03007654321')
            ->call('goToStep', 4)
            ->call('confirmBooking')
            ->assertHasNoErrors()
            ->assertSet('step', 5)
            ->assertDontSee('Print Receipt');

        $second = $component->get('createdBooking')->fresh();
        $this->assertSame('CONFIRMED', $second->status);
        $this->assertSame('Synthetic No Cash Guest', $second->customer_name);
        $this->assertSame('03007654321', $second->customer_phone);
        $this->assertSame('', (string) $second->customer_email);
        $this->assertSame('', (string) $second->customer_cnic);
        $this->assertSame('Walk-in front desk reservation.', $second->notes);
        $this->assertNull($second->package_id);
        $this->assertSame([], $second->addons_json);
        $this->assertSame(0.0, (float) $second->discount_amount);
        $this->assertSame(0.0, (float) $second->addons_total);
        $this->assertSame(0.0, (float) $second->advance_paid);
        $this->assertSame((float) $second->grand_total, (float) $second->balance_due);
        $this->assertSame(0, $second->payments()->count());
        $this->assertSame(1, $first->payments()->count());
        $this->assertSame('first-guest@example.test', $first->fresh()->customer_email);
        $this->assertSame('Synthetic first guest only', $first->fresh()->notes);
    }

    public function test_public_inquiry_success_hides_agreement_link_and_shows_reference(): void
    {
        [, , $hall] = $this->approvedVenue('inquiry-ui');

        $component = Livewire::test(WalkInBookingModal::class)
            ->set('isOpen', true)
            ->set('hall_id', $hall->id)
            ->set('event_date', Carbon::tomorrow()->toDateString())
            ->set('slot_type', 'EVENING')
            ->set('customer_name', 'Public Inquiry Guest')
            ->set('customer_phone', '03007654321')
            ->set('guest_count', 200)
            ->call('confirmBooking')
            ->assertHasNoErrors()
            ->assertSee('Inquiry Received')
            ->assertSee('Your date is not reserved yet.')
            ->assertSee('Save this reference for follow-up with the venue.')
            ->assertSeeHtml('id="booking-inquiry-reference" type="text" readonly')
            ->assertDontSee('You will be contacted shortly')
            ->assertDontSee('View Booking Summary');

        $booking = $component->get('createdBooking');
        $this->assertSame('INQUIRY', $booking->status);
        $this->assertSame('NEW_INQUIRY', $booking->pipeline_stage);
        $this->assertNull($booking->customer_id);
        $this->assertSame(0.0, (float) $booking->advance_paid);
        $this->assertSame(0, $booking->payments()->count());
        $component->assertSee($booking->booking_reference);
    }

    public function test_staff_chat_replies_are_persisted_into_the_selected_guest_thread(): void
    {
        [$tenant, , $hall] = $this->approvedVenue('chat');

        $owner = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Chat Hall Owner',
            'email' => 'chat-owner-'.$tenant->id.'@riwajgrand.com',
            'phone' => '+92 300 7770000',
            'role' => 'ROLE_TENANT_OWNER',
            'password' => Hash::make('password123'),
        ]);

        $guestIp = '203.0.113.7';
        $guestSession = 'guest-thread-hardening';
        HallChatMessage::create([
            'hall_id' => $hall->id,
            'ip_address' => $guestIp,
            'session_id' => $guestSession,
            'sender_type' => 'customer',
            'message_type' => 'text',
            'message' => 'Is this date available?',
        ]);

        $this->actingAs($owner);

        Livewire::test(HallChat::class, ['slug' => $hall->slug])
            ->call('setSelectedCustomer', $guestIp, $guestSession)
            ->set('newMessage', 'Yes, the date is available.')
            ->call('sendMessage')
            ->assertHasNoErrors();

        $reply = HallChatMessage::where('hall_id', $hall->id)
            ->where('sender_type', 'hall_owner')
            ->firstOrFail();

        $this->assertSame($guestIp, $reply->ip_address);
        $this->assertSame($guestSession, $reply->session_id);

        Livewire::test(HallChat::class, ['slug' => $hall->slug])
            ->set('newMessage', 'A reply without a selected guest.')
            ->call('sendMessage')
            ->assertHasErrors('newMessage');

        $this->assertSame(1, HallChatMessage::where('hall_id', $hall->id)->where('sender_type', 'hall_owner')->count());
    }

    public function test_public_seo_urls_are_filter_free_and_event_venue_json_ld_is_unique(): void
    {
        [, , $hall] = $this->approvedVenue('seo');

        $response = $this->get(route('hall.showcase', $hall->slug).'?city=Lahore&shift=EVENING');
        $response->assertOk();

        $response->assertSee('rel="canonical" href="'.route('hall.showcase', $hall->slug).'"', false);
        $response->assertSee('<meta property="og:url" content="'.route('hall.showcase', $hall->slug).'">', false);
        $this->assertSame(1, substr_count((string) $response->getContent(), '"@type":"EventVenue"'));

        $this->get(route('robots'))
            ->assertOk()
            ->assertSee('Sitemap: '.url('/sitemap.xml'), false);
    }
}
