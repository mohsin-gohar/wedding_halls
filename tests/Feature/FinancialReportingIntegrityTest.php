<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Hall;
use App\Models\Tenant;
use App\Models\Venue;
use App\Services\PlatformAnalyticsService;
use App\Support\PlatformMetrics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FinancialReportingIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_financial_ledger_foreign_keys_restrict_parent_deletion(): void
    {
        $driver = DB::connection()->getDriverName();

        $constraints = [
            ['expenses', 'expenses_tenant_id_foreign', 'tenant_id'],
            ['staff_payrolls', 'staff_payrolls_tenant_id_foreign', 'tenant_id'],
            ['purchase_orders', 'purchase_orders_tenant_id_foreign', 'tenant_id'],
            ['payments', 'payments_tenant_id_foreign', 'tenant_id'],
            ['payments', 'payments_booking_id_foreign', 'booking_id'],
            ['subscription_payments', 'subscription_payments_tenant_id_foreign', 'tenant_id'],
            ['audit_logs', 'audit_logs_tenant_id_foreign', 'tenant_id'],
            ['service_bookings', 'service_bookings_tenant_id_foreign', 'tenant_id'],
            ['service_bookings', 'service_bookings_customer_id_foreign', 'customer_id'],
            ['service_payments', 'service_payments_tenant_id_foreign', 'tenant_id'],
            ['service_payments', 'service_payments_service_booking_id_foreign', 'service_booking_id'],
            ['service_payments', 'service_payments_customer_id_foreign', 'customer_id'],
            ['vendor_payouts', 'vendor_payouts_tenant_id_foreign', 'tenant_id'],
            ['wallet_transactions', 'wallet_transactions_tenant_id_foreign', 'tenant_id'],
        ];

        if ($driver !== 'mysql') {
            // The hardening migration (2026_12_23_...) intentionally applies RESTRICT
            // on MySQL only; SQLite cannot drop/recreate named FKs the same way.
            // Confirm the FK columns exist on SQLite, then skip the RESTRICT-rule assertion.
            foreach ($constraints as [$table, $constraint, $column]) {
                $foreignKeys = DB::select("PRAGMA foreign_key_list('{$table}')");
                $match = collect($foreignKeys)->first(fn ($fk) => ($fk->from ?? null) === $column);
                $this->assertNotNull($match, "Missing financial foreign key {$constraint} on {$table}.{$column}.");
            }

            $this->markTestSkipped('Financial FK RESTRICT delete-rule is enforced by MySQL-specific hardening migrations; verified on MySQL.');
        }

        foreach ($constraints as [$table, $constraint]) {
            $result = DB::selectOne(
                'SELECT DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ?',
                [$table, $constraint],
            );

            $this->assertNotNull($result, "Missing financial foreign key {$constraint}.");
            $this->assertSame('RESTRICT', strtoupper($result->DELETE_RULE), "Unexpected delete rule for {$constraint}.");
        }
    }

    public function test_gmv_excludes_unconfirmed_hold_bookings(): void
    {
        $tenant = Tenant::create([
            'name' => 'GMV Test Group', 'slug' => 'gmv-test-group',
            'subdomain' => 'gmv-test-group', 'is_active' => true,
            'verification_status' => 'APPROVED',
        ]);
        $venue = Venue::create([
            'tenant_id' => $tenant->id, 'name' => 'GMV Venue', 'slug' => 'gmv-venue',
            'city' => 'Lahore', 'is_active' => true,
        ]);
        $hall = Hall::create([
            'tenant_id' => $tenant->id, 'venue_id' => $venue->id, 'name' => 'GMV Hall',
            'slug' => 'gmv-hall', 'min_capacity' => 50, 'max_capacity' => 500,
            'base_rent' => 100000, 'is_active' => true,
        ]);

        foreach ([['HOLD', 900000], ['CONFIRMED', 100000]] as [$status, $amount]) {
            Booking::create([
                'tenant_id' => $tenant->id, 'hall_id' => $hall->id,
                'customer_name' => 'GMV Test', 'customer_phone' => '+92 300 9999999',
                'event_date' => now()->toDateString(), 'slot_type' => 'EVENING',
                'guest_count' => 200, 'status' => $status, 'grand_total' => $amount,
            ]);
        }

        $data = app(PlatformAnalyticsService::class)->chartData('WEEKLY', 'gmv');

        $today = now()->format('D');
        $todayPoint = collect($data)->firstWhere('label', $today);
        $this->assertNotNull($todayPoint);
        // HOLD is pipeline value, not GMV: only the CONFIRMED 100,000 counts.
        $this->assertSame(100000.0, (float) $todayPoint['value']);

        PlatformMetrics::flush();
        $this->assertSame(100000.0, (float) PlatformMetrics::snapshot()['totalGmv']);
    }
}
