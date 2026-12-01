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
        $hall = Hall::query()->where('tenant_id', $tenant->id)->firstOrFail();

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
}
