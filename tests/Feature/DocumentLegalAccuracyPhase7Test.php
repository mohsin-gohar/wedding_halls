<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Hall;
use App\Models\Payment;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 7 — Documents & legal accuracy (F26).
 *
 * A document must never invent a tax number, phone number or venue. Labels must
 * reflect the real transaction type.
 */
class DocumentLegalAccuracyPhase7Test extends TestCase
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

        return $owner->fresh();
    }

    private function booking(): Booking
    {
        $hall = Hall::query()->firstOrFail();

        return Booking::create([
            'tenant_id' => $hall->tenant_id,
            'hall_id' => $hall->id,
            'booking_reference' => 'BK-'.strtoupper(substr(bin2hex(random_bytes(3)), 0, 6)),
            'customer_name' => 'Legal Client',
            'customer_phone' => '+92 300 1112233',
            'event_type' => 'Barat',
            'event_date' => now()->addDays(240)->toDateString(),
            'slot_type' => 'EVENING',
            'guest_count' => 200,
            'grand_total' => 500000,
            'advance_paid' => 0,
            'balance_due' => 500000,
            'status' => 'CONFIRMED',
        ]);
    }

    private function payment(Booking $booking, string $type = 'TOKEN_ADVANCE'): Payment
    {
        return Payment::create([
            'tenant_id' => $booking->tenant_id,
            'booking_id' => $booking->id,
            'amount' => 50000,
            'payment_type' => $type,
            'payment_method' => 'CASH',
            'receipt_no' => 'RG-RCP-'.strtoupper(substr(bin2hex(random_bytes(3)), 0, 6)),
            'status' => 'VERIFIED',
        ]);
    }

    /* -------------------------------------------------------------- invoice */

    public function test_invoice_never_invents_a_tax_number(): void
    {
        $owner = $this->owner();
        $booking = $this->booking();

        Tenant::query()->whereKey($booking->tenant_id)->update(['ntn_number' => null]);

        $this->actingAs($owner)
            ->get(route('documents.invoice', $booking->id))
            ->assertOk()
            ->assertDontSee('4209182-7')
            ->assertDontSee('Provincial PRA/SRB')
            ->assertDontSee('Official Tax Invoice');
    }

    public function test_invoice_shows_the_verified_tax_number_when_present(): void
    {
        $owner = $this->owner();
        $booking = $this->booking();

        Tenant::query()->whereKey($booking->tenant_id)->update(['ntn_number' => '1234567-8']);

        $this->actingAs($owner)
            ->get(route('documents.invoice', $booking->id))
            ->assertOk()
            ->assertSee('1234567-8')
            ->assertSee('Official Tax Invoice');
    }

    public function test_invoice_never_invents_a_phone_or_address(): void
    {
        $owner = $this->owner();
        $booking = $this->booking();

        Tenant::query()->whereKey($booking->tenant_id)->update([
            'phone' => null,
            'address' => null,
        ]);

        $this->actingAs($owner)
            ->get(route('documents.invoice', $booking->id))
            ->assertOk()
            ->assertDontSee('+92 300 1234567')
            ->assertDontSee('Main Boulevard, Lahore');
    }

    /* ------------------------------------------------------------- receipts */

    public function test_thermal_receipt_never_shows_a_fallback_phone(): void
    {
        $owner = $this->owner();
        $booking = $this->booking();
        $payment = $this->payment($booking);

        Tenant::query()->whereKey($booking->tenant_id)->update(['phone' => null]);

        $this->actingAs($owner)
            ->get(route('documents.receipt', $payment->id))
            ->assertOk()
            ->assertDontSee('+92 300 1234567');
    }

    public function test_payment_receipt_is_labelled_from_the_transaction_type(): void
    {
        $owner = $this->owner();
        $booking = $this->booking();

        $advance = $this->payment($booking, 'TOKEN_ADVANCE');
        $refund = $this->payment($booking, 'REFUND');

        $this->actingAs($owner)
            ->get(route('documents.receipt', $advance->id))
            ->assertOk()
            ->assertSee('CASH PAYMENT RECEIPT')
            ->assertDontSee('CASH REFUND VOUCHER');

        $this->actingAs($owner)
            ->get(route('documents.receipt', $refund->id))
            ->assertOk()
            ->assertSee('CASH REFUND VOUCHER');
    }

    /* ------------------------------------------------------------ agreement */

    public function test_agreement_never_invents_a_phone_or_venue(): void
    {
        $owner = $this->owner();
        $booking = $this->booking();

        Tenant::query()->whereKey($booking->tenant_id)->update(['phone' => null]);

        $this->actingAs($owner)
            ->get(route('documents.agreement', $booking->id))
            ->assertOk()
            ->assertDontSee('+92 300 1234567')
            ->assertDontSee('Main Banquet Complex')
            ->assertDontSee('Wedding_Hall Banquet & Events Group');
    }

    public function test_agreement_shows_the_real_tenant_name(): void
    {
        $owner = $this->owner();
        $booking = $this->booking();

        $name = Tenant::query()->whereKey($booking->tenant_id)->value('name');

        $this->actingAs($owner)
            ->get(route('documents.agreement', $booking->id))
            ->assertOk()
            ->assertSee($name)
            ->assertDontSee('WEDDING_HALL');
    }

    public function test_printable_booking_summary_does_not_invent_signed_terms(): void
    {
        $owner = $this->owner();
        $booking = $this->booking();

        $this->actingAs($owner)
            ->get(route('documents.agreement', $booking->id))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('BOOKING SUMMARY')
            ->assertSee($booking->booking_reference)
            ->assertSee('This summary is not a signed agreement')
            ->assertSee('notice exactly 14 days before the event')
            ->assertSee('not a historical agreed time')
            ->assertDontSee('OFFICIAL EVENT CONTRACT')
            ->assertDontSee('45 seconds')
            ->assertDontSee('50% second installment')
            ->assertDontSee('48 hours prior');

        $this->get(route('documents.agreement', ['id' => $booking->id, 'pdf' => 1]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertDownload("RiwajGrand_BookingSummary_{$booking->id}.pdf");

        $this->assertSame('CONFIRMED', $booking->fresh()->status);
        $this->assertEquals(0, (float) $booking->fresh()->advance_paid);
        $this->assertEquals(500000, (float) $booking->fresh()->balance_due);
    }

    /* ----------------------------------------------------------- quotation */

    public function test_quotation_never_invents_an_address(): void
    {
        $owner = $this->owner();
        $booking = $this->booking();

        Tenant::query()->whereKey($booking->tenant_id)->update(['address' => null]);

        $this->actingAs($owner)
            ->get(route('documents.quotation', $booking->id))
            ->assertOk()
            ->assertDontSee('Main Boulevard, Lahore');
    }
}
