<?php

namespace Tests\Feature;

use App\Exceptions\SlotAlreadyBookedException;
use App\Models\Hall;
use App\Models\User;
use App\Services\BookingService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 4 — Booking & reservation integrity.
 *
 * F25  real concurrency safety: the reservation mutex must be shared, and must
 *      be scoped per hall/date (not global, not per-process).
 */
class BookingIntegrityPhase4Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function payload(Hall $hall, string $date, string $slot = 'EVENING', string $name = 'Phase Four Client'): array
    {
        return [
            'hall_id' => $hall->id,
            'event_date' => $date,
            'slot_type' => $slot,
            'event_type' => 'Barat',
            'customer_name' => $name,
            'customer_phone' => '+92 300 8889900',
            'guest_count' => 150,
            'per_head_rate' => 1500,
            'hall_rent' => 90000,
            'advance_paid' => 0,
            'payment_method' => 'CASH',
        ];
    }

    public function test_reservation_lock_must_be_shared_outside_local_and_testing(): void
    {
        config(['booking.lock_store' => 'array']);
        $this->app['env'] = 'production';

        $hall = Hall::query()->firstOrFail();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Reservation locking requires a shared cache store');

        app(BookingService::class)->createReservation(
            $this->payload($hall, now()->addDays(320)->toDateString())
        );
    }

    public function test_same_slot_on_two_halls_of_one_tenant_is_allowed(): void
    {
        $hallA = Hall::query()->firstOrFail();
        $hallB = Hall::create([
            'tenant_id' => $hallA->tenant_id,
            'venue_id' => $hallA->venue_id,
            'name' => 'Second Hall '.uniqid(),
            'slug' => 'second-hall-'.uniqid(),
        ]);

        $date = now()->addDays(321)->toDateString();
        $service = app(BookingService::class);

        $a = $service->createReservation($this->payload($hallA, $date, 'EVENING', 'Hall A Client'));
        $b = $service->createReservation($this->payload($hallB, $date, 'EVENING', 'Hall B Client'));

        $this->assertNotSame($a->id, $b->id);
        $this->assertSame($hallA->id, $a->hall_id);
        $this->assertSame($hallB->id, $b->hall_id);
    }

    public function test_same_hall_same_slot_still_conflicts(): void
    {
        $hall = Hall::query()->firstOrFail();
        $date = now()->addDays(322)->toDateString();
        $service = app(BookingService::class);

        $service->createReservation($this->payload($hall, $date, 'AFTERNOON', 'First Client'));

        $this->expectException(SlotAlreadyBookedException::class);

        $service->createReservation($this->payload($hall, $date, 'AFTERNOON', 'Second Client'));
    }

    public function test_customer_cannot_confirm_a_booking_they_do_not_own(): void
    {
        $hall = Hall::query()->firstOrFail();
        $service = app(BookingService::class);

        $booking = $service->createReservation(
            $this->payload($hall, now()->addDays(323)->toDateString(), 'EVENING', 'Owner Client')
        );

        $otherCustomer = User::factory()->create([
            'role' => 'ROLE_CUSTOMER',
            'status' => 'ACTIVE',
            'phone' => '+92 300 8889901',
        ]);

        $this->actingAs($otherCustomer);

        $this->expectException(AuthorizationException::class);

        $service->transitionStatus($booking, 'CANCELLED');
    }

    public function test_past_dated_hold_cannot_be_confirmed(): void
    {
        $hall = Hall::query()->firstOrFail();
        $service = app(BookingService::class);

        $booking = $service->createReservation(
            $this->payload($hall, now()->addDays(324)->toDateString())
        );

        $booking->update(['event_date' => now()->subDay()->toDateString()]);

        $this->expectException(\InvalidArgumentException::class);

        $service->transitionStatus($booking->fresh(), 'CONFIRMED');
    }
}
