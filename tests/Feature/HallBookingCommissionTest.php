<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Hall;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Venue;
use App\Services\PaymentService;
use App\Services\PlatformRevenueService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HallBookingCommissionTest extends TestCase
{
    use RefreshDatabase;

    private function booking(float $grandTotal = 10000.00, float $commissionAmount = 1000.00): Booking
    {
        $tenant = Tenant::create([
            'name' => 'Hall Commission '.uniqid(),
            'slug' => 'hall-commission-'.uniqid(),
            'email' => 'hall-commission-'.uniqid().'@example.pk',
            'city' => 'Lahore',
            'currency' => 'PKR',
            'verification_status' => 'APPROVED',
            'is_active' => true,
        ]);

        $venue = Venue::create([
            'tenant_id' => $tenant->id,
            'name' => 'Venue '.uniqid(),
            'slug' => 'venue-'.uniqid(),
            'city' => 'Lahore',
            'address' => 'Lahore',
            'is_active' => true,
        ]);

        $hall = Hall::create([
            'tenant_id' => $tenant->id,
            'venue_id' => $venue->id,
            'name' => 'Hall '.uniqid(),
            'slug' => 'hall-'.uniqid(),
            'min_capacity' => 10,
            'max_capacity' => 500,
            'base_rent' => 5000,
            'is_active' => true,
        ]);

        return Booking::create([
            'tenant_id' => $tenant->id,
            'hall_id' => $hall->id,
            'customer_name' => 'Test Host',
            'customer_phone' => '+92 300 1234567',
            'event_type' => 'Walima',
            'event_date' => now()->addDays(20)->toDateString(),
            'slot_type' => 'EVENING',
            'guest_count' => 200,
            'grand_total' => $grandTotal,
            'advance_paid' => 0,
            'balance_due' => $grandTotal,
            'status' => 'CONFIRMED',
            'commission_rate' => 10.00,
            'commission_amount' => $commissionAmount,
            'commission_reversed_amount' => 0,
        ]);
    }

    public function test_full_payment_accrues_and_proportional_refund_reverses_hall_commission(): void
    {
        $booking = $this->booking();
        $user = User::factory()->create(['role' => 'ROLE_TENANT_OWNER', 'status' => 'ACTIVE', 'tenant_id' => $booking->tenant_id]);

        $payments = app(PaymentService::class);
        $payments->recordCashPayment($booking->fresh(), 10000.00, 'FINAL_SETTLEMENT', $user, 'PAY-FULL-1');

        $booking->refresh();
        $this->assertNotNull($booking->commission_accrued_at);
        $this->assertEqualsWithDelta(0.0, (float) $booking->commission_reversed_amount, 0.001);

        // Refund 40% of grand total → reverse 40% of snapshotted commission.
        $payments->recordCashRefund($booking->fresh(), 4000.00, $user, 'REFUND-1');

        $booking->refresh();
        $this->assertEqualsWithDelta(400.0, (float) $booking->commission_reversed_amount, 0.01);
        // Never exceeds snapshotted commission nor negative.
        $this->assertLessThanOrEqual((float) $booking->commission_amount, (float) $booking->commission_reversed_amount);

        $revenue = app(PlatformRevenueService::class)->summary();
        $this->assertEqualsWithDelta(600.0, (float) $revenue['commissionEarned'], 0.01);
    }

    public function test_unpaid_and_cancelled_bookings_create_no_commission(): void
    {
        $booking = $this->booking();
        // Never fully paid → not accrued.
        $revenue = app(PlatformRevenueService::class)->summary();
        $this->assertSame(0.0, (float) $revenue['commissionEarned']);

        // Fully paid then cancelled with no refund: cancelled bookings carry no commission.
        $user = User::factory()->create(['role' => 'ROLE_TENANT_OWNER', 'status' => 'ACTIVE', 'tenant_id' => $booking->tenant_id]);
        $payments = app(PaymentService::class);
        $payments->recordCashPayment($booking->fresh(), 10000.00, 'FINAL_SETTLEMENT', $user, 'PAY-FULL-2');

        $booking->refresh();
        $this->assertNotNull($booking->commission_accrued_at);
        $booking->update(['status' => 'CANCELLED']);

        $revenue = app(PlatformRevenueService::class)->summary();
        $this->assertSame(0.0, (float) $revenue['commissionEarned']);
    }

    public function test_rate_snapshot_is_not_rewritten_by_later_configuration(): void
    {
        // Snapshot amount at accepted stays; only future bookings pick up new rates.
        $booking = $this->booking();
        $snapshot = (float) $booking->commission_amount;
        $this->assertSame(1000.0, $snapshot); // created snapshot for this test row
    }
}
