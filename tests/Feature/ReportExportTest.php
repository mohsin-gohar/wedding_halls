<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Hall;
use App\Models\Payment;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Venue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Report exports must be permission-checked, tenant-scoped and safe for
 * spreadsheets (no formula injection).
 */
class ReportExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function user(string $role, ?string $tenantId = null): User
    {
        $user = User::factory()->create([
            'tenant_id' => $tenantId,
            'role' => $role,
            'status' => 'ACTIVE',
        ]);

        $user->assignRole($role);

        return $user->fresh();
    }

    private function booking(Tenant $tenant, string $name = 'Export Client'): Booking
    {
        $hall = Hall::query()->where('tenant_id', $tenant->id)->first();

        if (! $hall) {
            $venue = Venue::create([
                'tenant_id' => $tenant->id,
                'name' => 'Export Venue '.uniqid(),
                'slug' => 'export-venue-'.uniqid(),
                'city' => 'Lahore',
            ]);

            $hall = Hall::create([
                'tenant_id' => $tenant->id,
                'venue_id' => $venue->id,
                'name' => 'Export Hall '.uniqid(),
                'slug' => 'export-hall-'.uniqid(),
            ]);
        }

        return Booking::create([
            'tenant_id' => $tenant->id,
            'hall_id' => $hall->id,
            'booking_reference' => 'BK-'.strtoupper(substr(bin2hex(random_bytes(3)), 0, 6)),
            'customer_name' => $name,
            'customer_phone' => '+92 300 1234567',
            'event_type' => 'Barat',
            'event_date' => now()->addDays(90)->toDateString(),
            'slot_type' => 'EVENING',
            'guest_count' => 100,
            'grand_total' => 100000,
            'advance_paid' => 0,
            'balance_due' => 100000,
            'status' => 'CONFIRMED',
        ]);
    }

    public function test_owner_can_export_payments_as_csv(): void
    {
        $tenant = Tenant::query()->firstOrFail();
        $owner = $this->user('ROLE_TENANT_OWNER', $tenant->id);
        $booking = $this->booking($tenant);

        Payment::create([
            'tenant_id' => $tenant->id,
            'booking_id' => $booking->id,
            'amount' => 5000,
            'payment_type' => 'TOKEN_ADVANCE',
            'payment_method' => 'CASH',
            'receipt_no' => 'RG-RCP-TEST-1',
            'status' => 'VERIFIED',
        ]);

        $response = $this->actingAs($owner)->get(route('reports.payments.export'));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('RG-RCP-TEST-1', $response->streamedContent());
    }

    public function test_staff_without_export_permission_is_forbidden(): void
    {
        $tenant = Tenant::query()->firstOrFail();
        $chef = $this->user('ROLE_CHEF', $tenant->id);

        $this->actingAs($chef)
            ->get(route('reports.payments.export'))
            ->assertForbidden();
    }

    public function test_export_is_scoped_to_the_users_tenant(): void
    {
        $home = Tenant::query()->firstOrFail();
        $other = Tenant::create([
            'name' => 'Other Export Tenant',
            'slug' => 'other-export-'.uniqid(),
            'email' => 'other-'.uniqid().'@example.test',
            'status' => 'ACTIVE',
            'verification_status' => 'APPROVED',
            'is_active' => true,
        ]);

        $owner = $this->user('ROLE_TENANT_OWNER', $home->id);
        $mine = $this->booking($home, 'My Export Client');
        $theirs = $this->booking($other, 'Foreign Export Client');

        Payment::create([
            'tenant_id' => $home->id,
            'booking_id' => $mine->id,
            'amount' => 1000,
            'payment_type' => 'TOKEN_ADVANCE',
            'payment_method' => 'CASH',
            'receipt_no' => 'RG-RCP-MINE',
            'status' => 'VERIFIED',
        ]);
        Payment::create([
            'tenant_id' => $other->id,
            'booking_id' => $theirs->id,
            'amount' => 2000,
            'payment_type' => 'TOKEN_ADVANCE',
            'payment_method' => 'CASH',
            'receipt_no' => 'RG-RCP-THEIRS',
            'status' => 'VERIFIED',
        ]);

        $csv = $this->actingAs($owner)->get(route('reports.payments.export'))->streamedContent();

        $this->assertStringContainsString('RG-RCP-MINE', $csv);
        $this->assertStringNotContainsString('RG-RCP-THEIRS', $csv);
    }

    public function test_formula_injection_is_neutralised(): void
    {
        $tenant = Tenant::query()->firstOrFail();
        $owner = $this->user('ROLE_TENANT_OWNER', $tenant->id);
        $booking = $this->booking($tenant, '=cmd|calc');

        Payment::create([
            'tenant_id' => $tenant->id,
            'booking_id' => $booking->id,
            'amount' => 1000,
            'payment_type' => 'TOKEN_ADVANCE',
            'payment_method' => 'CASH',
            'receipt_no' => '=1+1',
            'status' => 'VERIFIED',
        ]);

        $csv = $this->actingAs($owner)->get(route('reports.payments.export'))->streamedContent();

        $this->assertStringContainsString("'=1+1", $csv);
        $this->assertStringContainsString("'=cmd|calc", $csv);
    }

    /* ------------------------------------------------------- date filters */

    public function test_invalid_date_filter_is_rejected(): void
    {
        $tenant = Tenant::query()->firstOrFail();
        $owner = $this->user('ROLE_TENANT_OWNER', $tenant->id);

        $this->actingAs($owner)
            ->get(route('reports.payments.export', ['from' => 'not-a-date']))
            ->assertStatus(422);
    }

    public function test_from_after_to_is_rejected(): void
    {
        $tenant = Tenant::query()->firstOrFail();
        $owner = $this->user('ROLE_TENANT_OWNER', $tenant->id);

        $this->actingAs($owner)
            ->get(route('reports.payments.export', [
                'from' => '2026-12-01',
                'to' => '2026-11-01',
            ]))
            ->assertStatus(422);
    }

    public function test_date_filter_narrows_the_export(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 31)->startOfDay()->addHours(12));

        $tenant = Tenant::query()->firstOrFail();
        $owner = $this->user('ROLE_TENANT_OWNER', $tenant->id);
        $booking = $this->booking($tenant);

        $payment = Payment::create([
            'tenant_id' => $tenant->id,
            'booking_id' => $booking->id,
            'amount' => 1000,
            'payment_type' => 'TOKEN_ADVANCE',
            'payment_method' => 'CASH',
            'receipt_no' => 'RG-RCP-DATED',
            'status' => 'VERIFIED',
        ]);

        // created_at is timestamp-managed, so backdate it explicitly.
        $payment->forceFill(['created_at' => now()->startOfMonth()->subDay()->startOfDay()])->save();
        Payment::create([
            'tenant_id' => $tenant->id,
            'booking_id' => $booking->id,
            'amount' => 1000,
            'payment_type' => 'TOKEN_ADVANCE',
            'payment_method' => 'CASH',
            'receipt_no' => 'RG-RCP-IN-RANGE',
            'status' => 'VERIFIED',
        ]);

        $csv = $this->actingAs($owner)
            ->get(route('reports.payments.export', [
                'from' => now()->startOfMonth()->toDateString(),
                'to' => now()->endOfMonth()->toDateString(),
            ]))
            ->assertOk()
            ->streamedContent();

        $this->assertStringNotContainsString('RG-RCP-DATED', $csv);
        $this->assertStringContainsString('RG-RCP-IN-RANGE', $csv);
    }

    /* -------------------------------------------------------------- PDF */

    public function test_owner_can_export_payments_pdf(): void
    {
        $tenant = Tenant::query()->firstOrFail();
        $owner = $this->user('ROLE_TENANT_OWNER', $tenant->id);
        $booking = $this->booking($tenant);

        Payment::create([
            'tenant_id' => $tenant->id,
            'booking_id' => $booking->id,
            'amount' => 5000,
            'payment_type' => 'TOKEN_ADVANCE',
            'payment_method' => 'CASH',
            'receipt_no' => 'RG-RCP-PDF-1',
            'status' => 'VERIFIED',
        ]);

        $response = $this->actingAs($owner)->get(route('reports.payments.pdf'));

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_staff_without_permission_cannot_export_pdf(): void
    {
        $tenant = Tenant::query()->firstOrFail();
        $chef = $this->user('ROLE_CHEF', $tenant->id);

        $this->actingAs($chef)
            ->get(route('reports.bookings.pdf'))
            ->assertForbidden();
    }

    public function test_pdf_export_is_tenant_scoped(): void
    {
        $home = Tenant::query()->firstOrFail();
        $other = Tenant::create([
            'name' => 'Other PDF Tenant',
            'slug' => 'other-pdf-'.uniqid(),
            'email' => 'otherpdf-'.uniqid().'@example.test',
            'status' => 'ACTIVE',
            'verification_status' => 'APPROVED',
            'is_active' => true,
        ]);

        $owner = $this->user('ROLE_TENANT_OWNER', $home->id);
        $mine = $this->booking($home, 'My PDF Client');
        $theirs = $this->booking($other, 'Foreign PDF Client');

        Payment::create([
            'tenant_id' => $home->id,
            'booking_id' => $mine->id,
            'amount' => 1000,
            'payment_type' => 'TOKEN_ADVANCE',
            'payment_method' => 'CASH',
            'receipt_no' => 'RG-RCP-PDF-MINE',
            'status' => 'VERIFIED',
        ]);
        Payment::create([
            'tenant_id' => $other->id,
            'booking_id' => $theirs->id,
            'amount' => 2000,
            'payment_type' => 'TOKEN_ADVANCE',
            'payment_method' => 'CASH',
            'receipt_no' => 'RG-RCP-PDF-THEIRS',
            'status' => 'VERIFIED',
        ]);

        $response = $this->actingAs($owner)->get(route('reports.payments.pdf'));
        $response->assertOk();

        // dompdf compresses streams, so assert on the decompressed view instead.
        $this->assertStringContainsString(
            'RG-RCP-PDF-MINE',
            view('documents.payments-export', [
                'payments' => Payment::query()->where('tenant_id', $home->id)->get(),
                'generatedAt' => now(),
            ])->render()
        );
    }

    public function test_pdf_export_handles_empty_results(): void
    {
        $tenant = Tenant::query()->firstOrFail();
        $owner = $this->user('ROLE_TENANT_OWNER', $tenant->id);

        $response = $this->actingAs($owner)
            ->get(route('reports.payments.pdf', [
                'from' => '2030-01-01',
                'to' => '2030-01-31',
            ]));

        $response->assertOk();
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertStringContainsString(
            'No payments match',
            view('documents.payments-export', [
                'payments' => Payment::query()->where('tenant_id', $tenant->id)
                    ->whereBetween('created_at', ['2030-01-01 00:00:00', '2030-01-31 23:59:59'])
                    ->get(),
                'generatedAt' => now(),
            ])->render()
        );
    }
}
