<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Hall;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PaymentService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 5 — Finance & accounting integrity (cash-only policy).
 *
 * F16 marketing must not claim "Zero Commission" while the platform settles
 *     commission on service bookings.
 * Ledger rules: no overpayment, no over-refund, tenant-scoped summaries.
 */
class FinanceIntegrityPhase5Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function owner(): User
    {
        $hall = Hall::query()->firstOrFail();

        $owner = User::factory()->create([
            'tenant_id' => $hall->tenant_id,
            'role' => 'ROLE_TENANT_OWNER',
            'status' => 'ACTIVE',
        ]);

        $owner->assignRole('ROLE_TENANT_OWNER');
        $owner->givePermissionTo(['payments.record', 'payments.refund']);

        return $owner->fresh();
    }

    private function booking(float $total = 100000): Booking
    {
        $hall = Hall::query()->firstOrFail();

        return Booking::create([
            'tenant_id' => $hall->tenant_id,
            'hall_id' => $hall->id,
            'booking_reference' => 'BK-'.strtoupper(substr(bin2hex(random_bytes(3)), 0, 6)),
            'customer_name' => 'Finance Client',
            'customer_phone' => '+92 300 1234567',
            'event_type' => 'Barat',
            'event_date' => now()->addDays(200)->toDateString(),
            'slot_type' => 'EVENING',
            'guest_count' => 200,
            'grand_total' => $total,
            'advance_paid' => 0,
            'balance_due' => $total,
            'status' => 'CONFIRMED',
        ]);
    }

    /* ----------------------------------------------------------------- F16 */

    public function test_public_services_page_does_not_claim_zero_commission(): void
    {
        $this->get(route('public.services'))
            ->assertOk()
            ->assertDontSee('Zero Commission')
            ->assertSee('Zero Listing Fee');
    }

    /* ------------------------------------------------------- ledger rules */

    public function test_cash_payment_cannot_exceed_outstanding_balance(): void
    {
        $booking = $this->booking(50000);
        $service = app(PaymentService::class);

        $service->recordCashPayment($booking, 30000, 'TOKEN_ADVANCE', $this->owner());

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('outstanding balance');

        $service->recordCashPayment($booking->fresh(), 30000, 'SECOND_INSTALLMENT', $this->owner());
    }

    public function test_refund_cannot_exceed_cash_actually_received(): void
    {
        $booking = $this->booking(50000);
        $service = app(PaymentService::class);
        $owner = $this->owner();

        $service->recordCashPayment($booking, 20000, 'TOKEN_ADVANCE', $owner);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Refund exceeds the amount received');

        $service->recordCashRefund($booking->fresh(), 25000, $owner);
    }

    public function test_partial_refund_reduces_the_balance_and_is_audited(): void
    {
        $booking = $this->booking(50000);
        $service = app(PaymentService::class);
        $owner = $this->owner();

        $service->recordCashPayment($booking, 20000, 'TOKEN_ADVANCE', $owner);
        $service->recordCashRefund($booking->fresh(), 5000, $owner);

        $fresh = $booking->fresh();

        $this->assertEquals(15000.0, (float) $fresh->advance_paid);
        $this->assertEquals(35000.0, (float) $fresh->balance_due);
        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $fresh->tenant_id,
            'action' => 'payments.refund',
        ]);
    }

    public function test_payment_summary_is_scoped_to_the_requested_tenant(): void
    {
        $booking = $this->booking(50000);
        $owner = $this->owner();

        app(PaymentService::class)->recordCashPayment($booking, 20000, 'TOKEN_ADVANCE', $owner);

        $summary = app(PaymentService::class)->getPaymentSummary($booking->tenant_id, 'MONTHLY');

        $this->assertGreaterThanOrEqual(20000.0, (float) $summary['total_amount']);
        $this->assertTrue($summary['cash_only']);
        $this->assertArrayHasKey('CASH', $summary['by_method']);
        $this->assertSame('MONTHLY', $summary['period']);

        // Regression: mutable Carbon ranges must not collapse to a single bound.
        $weekly = app(PaymentService::class)->getPaymentSummary($booking->tenant_id, 'WEEKLY');
        $daily = app(PaymentService::class)->getPaymentSummary($booking->tenant_id, 'DAILY');

        $this->assertGreaterThanOrEqual(20000.0, (float) $weekly['total_amount']);
        $this->assertGreaterThanOrEqual(20000.0, (float) $daily['total_amount']);

        // A different tenant must not see this income.
        $other = Tenant::query()->where('id', '!=', $booking->tenant_id)->firstOrFail();
        $otherSummary = app(PaymentService::class)->getPaymentSummary($other->id, 'MONTHLY');

        $this->assertSame(0.0, (float) $otherSummary['total_amount']);
    }

    public function test_negative_amounts_are_rejected(): void
    {
        $booking = $this->booking(50000);

        $this->expectException(\InvalidArgumentException::class);

        app(PaymentService::class)->recordCashPayment($booking, -100, 'TOKEN_ADVANCE', $this->owner());
    }

    public function test_only_cash_is_accepted_for_new_financial_writes(): void
    {
        $booking = $this->booking(50000);

        $this->expectException(\InvalidArgumentException::class);

        app(PaymentService::class)->recordCashPayment($booking, 1000, 'CARD', $this->owner());
    }

    public function test_payments_table_rejects_non_cash_methods(): void
    {
        $booking = $this->booking(50000);
        $owner = $this->owner();

        $this->expectException(QueryException::class);

        DB::table('payments')->insert([
            'id' => (string) Str::uuid(),
            'tenant_id' => $booking->tenant_id,
            'booking_id' => $booking->id,
            'amount' => 1000,
            'payment_type' => 'TOKEN_ADVANCE',
            'payment_method' => 'CARD',
            'status' => 'VERIFIED',
            'received_by' => $owner->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
