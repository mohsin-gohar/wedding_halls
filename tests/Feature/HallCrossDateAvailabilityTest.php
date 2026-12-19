<?php

namespace Tests\Feature;

use App\Exceptions\SlotAlreadyBookedException;
use App\Livewire\CalendarShiftGrid;
use App\Livewire\PublicAvailabilityChecker;
use App\Livewire\PublicHallDetails;
use App\Models\Booking;
use App\Models\Hall;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Venue;
use App\Services\BookingService;
use App\Services\HallAvailabilityService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class HallCrossDateAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_grid_month_and_booking_writer_reject_neighbours_overlapping_an_overnight_shift(): void
    {
        [$tenant, $hall] = $this->fixture();
        $tenant->update(['shift_windows' => ['AFTERNOON' => ['start' => '01:00', 'end' => '03:00']]]);
        $first = Carbon::today()->addMonth()->endOfMonth();
        $second = $first->copy()->addDay();
        $existing = Booking::create($this->data($hall, $first, 'NIGHT'));
        $availability = app(HallAvailabilityService::class);

        $this->assertTrue(app(BookingService::class)->checkSlotAvailability($hall->id, $first->toDateString(), 'AFTERNOON'));
        $this->assertFalse(app(BookingService::class)->checkSlotAvailability($hall->id, $second->toDateString(), 'AFTERNOON'));
        $this->assertSame($existing->id, $availability->blockedSlotsForHalls([$hall->id], $second)['bookings'][$hall->id.'_AFTERNOON']->id);
        $this->assertTrue($availability->monthBlockedSlots($hall, $second, $second->copy()->endOfMonth())[$second->toDateString()]['AFTERNOON']);
        $this->assertTrue($availability->blockedSlotsForHallsInRange([$hall->id], $second, $second->copy()->addDays(3))[$second->toDateString()]['halls'][$hall->id]['AFTERNOON']);

        $this->withoutVite();
        Livewire::test(PublicAvailabilityChecker::class)->call('setDate', $second->toDateString())
            ->assertSee('Booked');

        $owner = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'ROLE_TENANT_OWNER', 'status' => 'ACTIVE']);
        Livewire::actingAs($owner)->test(CalendarShiftGrid::class)
            ->set('anchorDate', $second->toDateString())->call('setView', 'day')
            ->assertSee('Blocked by another shift');
        $this->actingAs($owner);
        $this->expectException(SlotAlreadyBookedException::class);
        app(BookingService::class)->createReservation($this->data($hall, $second, 'AFTERNOON'));
    }

    public function test_booking_status_change_rechecks_neighbours_even_if_inquiry_was_already_entered(): void
    {
        [$tenant, $hall] = $this->fixture();
        $tenant->update(['shift_windows' => ['AFTERNOON' => ['start' => '02:30', 'end' => '04:00']], 'shift_buffer_minutes' => 45]);
        $date = Carbon::today()->addDays(5);
        Booking::create($this->data($hall, $date->copy()->addDay(), 'AFTERNOON'));
        $inquiry = Booking::create([...$this->data($hall, $date, 'NIGHT'), 'status' => 'INQUIRY']);

        $this->assertFalse(app(HallAvailabilityService::class)->isSlotAvailable($hall->id, $date, 'NIGHT'));
        $this->assertTrue(app(HallAvailabilityService::class)->isSlotAvailable($hall->id, $date, 'EVENING'));
        // An equal gap fits the turnover window.
        $tenant->update(['shift_buffer_minutes' => 30]);
        $this->assertTrue(app(HallAvailabilityService::class)->isSlotAvailable($hall->id, $date, 'NIGHT'));
        $tenant->update(['shift_buffer_minutes' => 45]);
        $owner = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'ROLE_TENANT_OWNER', 'status' => 'ACTIVE']);
        $this->actingAs($owner);
        $this->expectException(SlotAlreadyBookedException::class);
        app(BookingService::class)->transitionStatus($inquiry, 'CONFIRMED');
    }

    public function test_long_turnover_can_reach_two_calendar_dates(): void
    {
        [$tenant, $hall] = $this->fixture();
        $tenant->update([
            'shift_windows' => [
                'NIGHT' => ['start' => '23:00', 'end' => '22:00'],
                'AFTERNOON' => ['start' => '01:00', 'end' => '03:00'],
            ],
            'shift_buffer_minutes' => 181,
        ]);
        $first = Carbon::today()->addDays(5);
        $third = $first->copy()->addDays(2);
        Booking::create($this->data($hall, $first, 'NIGHT'));
        $availability = app(HallAvailabilityService::class);

        $this->assertFalse($availability->isSlotAvailable($hall->id, $third, 'AFTERNOON'));
        $this->assertTrue($availability->monthBlockedSlots($hall, $third, $third)[$third->toDateString()]['AFTERNOON']);
    }

    public function test_hall_calendar_and_writer_use_local_day_at_karachi_new_year_midnight(): void
    {
        [$tenant, $hall] = $this->fixture();
        $this->travelTo(Carbon::parse('2026-12-31 19:01:00', 'UTC'));

        $this->withoutVite();
        Livewire::withQueryParams(['date' => '2026-12-31'])
            ->test(PublicHallDetails::class, ['slug' => $hall->slug])
            ->assertSet('calendarMonth', '2027-01')
            ->assertSet('selectedDate', '2027-01-01');

        $owner = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'ROLE_TENANT_OWNER', 'status' => 'ACTIVE']);
        $this->actingAs($owner);
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The event date cannot be in the past.');
        app(BookingService::class)->createReservation($this->data($hall, Carbon::parse('2026-12-31'), 'NIGHT'));
    }

    private function fixture(): array
    {
        $tenant = Tenant::create([
            'name' => 'Venue local-time fixture',
            'slug' => 'venue-date-fixture',
            'city' => 'Karachi',
            'timezone' => 'Asia/Karachi',
            'verification_status' => 'APPROVED',
            'is_active' => true,
            'marketplace_visible' => true,
            'subscription_status' => 'ACTIVE',
            'subscription_expires_at' => Carbon::today()->addYears(2),
        ]);
        $venue = Venue::create(['tenant_id' => $tenant->id, 'name' => 'Date Fixture Complex', 'slug' => 'venue-date-complex', 'city' => 'Karachi', 'is_active' => true]);
        $hall = Hall::create(['tenant_id' => $tenant->id, 'venue_id' => $venue->id, 'name' => 'Date Fixture Hall', 'min_capacity' => 50, 'max_capacity' => 500, 'base_rent' => 1000, 'listing_status' => Hall::LISTING_STATUS_LISTED, 'is_active' => true]);

        return [$tenant, $hall];
    }

    private function data(Hall $hall, Carbon $date, string $slot): array
    {
        return [
            'tenant_id' => $hall->tenant_id,
            'hall_id' => $hall->id,
            'customer_name' => 'Date Fixture Guest',
            'customer_phone' => '+92 300 5550000',
            'customer_email' => 'dates@example.test',
            'event_type' => 'Barat',
            'event_date' => $date->toDateString(),
            'slot_type' => $slot,
            'guest_count' => 150,
            'grand_total' => 1000,
            'status' => 'CONFIRMED',
        ];
    }
}
