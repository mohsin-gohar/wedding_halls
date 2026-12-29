<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Hall;
use App\Models\ServiceBooking;
use App\Models\User;
use Database\Seeders\AnalyticsDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Phase 3 — Database & data-integrity regression coverage.
 *
 * F1  historical utility backfill date handling
 * F7  booking reference collision safety
 * F20 financial foreign keys actually enforced (restrict) instead of skipped
 * F22 analytics seeder must never run in production
 */
class DatabaseIntegrityPhase3Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    /* ------------------------------------------------------------------ F1 */

    public function test_utility_backfill_resolves_dates_safely(): void
    {
        $migration = require base_path('database/migrations/2026_12_22_000003_backfill_utility_expense_links.php');

        $method = new \ReflectionMethod($migration, 'resolveExpenseDate');
        $method->setAccessible(true);

        // Raw DB rows deliver created_at as a string.
        $this->assertSame('2026-11-05', $method->invoke($migration, '2026-11-05 10:00:00'));
        $this->assertSame('2026-11-05', $method->invoke($migration, '2026-11-05'));

        // Null / empty / garbage must fall back to today, never crash.
        $this->assertSame(now()->toDateString(), $method->invoke($migration, null));
        $this->assertSame(now()->toDateString(), $method->invoke($migration, ''));
        $this->assertSame(now()->toDateString(), $method->invoke($migration, 'not-a-date'));
    }

    /* ------------------------------------------------------------------ F7 */

    public function test_booking_references_are_unique_and_well_formed(): void
    {
        $references = [];
        $hall = Hall::query()->firstOrFail();
        $customer = User::query()->where('role', 'ROLE_CUSTOMER')->firstOrFail();

        // A generated reference is checked against existing bookings, not
        // against unrelated random draws that have never been persisted.
        for ($i = 0; $i < 200; $i++) {
            $reference = Booking::generateReference();
            $this->assertMatchesRegularExpression('/^BK-[0-9]{6}-[0-9A-F]{6}$/', $reference);
            $this->assertDatabaseMissing('bookings', ['booking_reference' => $reference]);

            Booking::create([
                'tenant_id' => $hall->tenant_id,
                'hall_id' => $hall->id,
                'customer_id' => $customer->id,
                'booking_reference' => $reference,
                'customer_name' => $customer->name,
                'customer_phone' => $customer->phone,
                'event_type' => 'Synthetic Reference Check',
                'event_date' => now()->addDays(365 + $i)->toDateString(),
                'slot_type' => 'EVENING',
                'guest_count' => 100,
                'per_head_rate' => 100,
                'hall_rent' => 1000,
                'grand_total' => 11000,
                'advance_paid' => 0,
                'balance_due' => 11000,
                'status' => 'INQUIRY',
            ]);

            $references[] = $reference;
        }

        $this->assertSame(count($references), count(array_unique($references)));
        $this->assertSame(200, Booking::query()->whereIn('booking_reference', $references)->count());
    }

    public function test_service_booking_references_are_unique(): void
    {
        $references = [];
        $hall = Hall::query()->firstOrFail();
        $customer = User::query()->where('role', 'ROLE_CUSTOMER')->firstOrFail();

        for ($i = 0; $i < 200; $i++) {
            $reference = ServiceBooking::generateReference();
            $this->assertMatchesRegularExpression('/^RG-SB-[0-9A-F]{6}$/', $reference);
            $this->assertDatabaseMissing('service_bookings', ['booking_reference' => $reference]);

            ServiceBooking::create([
                'tenant_id' => $hall->tenant_id,
                'customer_id' => $customer->id,
                'booking_reference' => $reference,
                'event_name' => 'Synthetic Reference Check',
                'event_date' => now()->addDays(365 + $i)->toDateString(),
                'quoted_amount' => 1000,
                'discount_amount' => 0,
                'status' => 'CONFIRMED',
                'payment_status' => 'UNPAID',
            ]);

            $references[] = $reference;
        }

        $this->assertSame(count($references), count(array_unique($references)));
        $this->assertSame(200, ServiceBooking::query()->whereIn('booking_reference', $references)->count());
    }

    /* ----------------------------------------------------------------- F20 */

    public function test_financial_foreign_keys_are_enforced_as_restrict(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver !== 'mysql') {
            // The hardening migration (2026_12_23_...) intentionally applies RESTRICT
            // on MySQL only; SQLite cannot drop/recreate named FKs the same way.
            // Confirm the FK columns exist on SQLite, then skip the RESTRICT-rule assertion.
            $expected = [
                ['payments', 'booking_id'],
                ['payments', 'tenant_id'],
                ['service_payments', 'service_booking_id'],
                ['expenses', 'tenant_id'],
            ];

            foreach ($expected as [$table, $column]) {
                $foreignKeys = DB::select("PRAGMA foreign_key_list('{$table}')");
                $match = collect($foreignKeys)->first(fn ($fk) => ($fk->from ?? null) === $column);
                $this->assertNotNull($match, "Missing financial foreign key on {$table}.{$column}.");
            }

            $this->markTestSkipped('Financial FK RESTRICT delete-rule is enforced by MySQL-specific hardening migrations; verified on MySQL.');
        }

        $rules = DB::select(
            'SELECT rc.TABLE_NAME, rc.CONSTRAINT_NAME, rc.DELETE_RULE
             FROM information_schema.REFERENTIAL_CONSTRAINTS rc
             WHERE rc.CONSTRAINT_SCHEMA = DATABASE()
               AND rc.CONSTRAINT_NAME IN (?, ?, ?, ?)',
            [
                'payments_booking_id_foreign',
                'payments_tenant_id_foreign',
                'service_payments_service_booking_id_foreign',
                'expenses_tenant_id_foreign',
            ]
        );

        $this->assertNotEmpty($rules, 'Expected financial foreign keys to exist after migration.');

        foreach ($rules as $rule) {
            $this->assertSame(
                'RESTRICT',
                strtoupper($rule->DELETE_RULE),
                "{$rule->TABLE_NAME}.{$rule->CONSTRAINT_NAME} must be RESTRICT on delete."
            );
        }
    }

    /* ----------------------------------------------------------------- F22 */

    public function test_analytics_seeder_refuses_to_run_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('AnalyticsDataSeeder is for local/staging QA only');

        (new AnalyticsDataSeeder)->run();
    }

    /* ------------------------------------------------- migration sanity */

    public function test_no_pending_migrations_remain(): void
    {
        Artisan::call('migrate:status');
        $output = Artisan::output();

        $this->assertStringNotContainsStringIgnoringCase('Pending', $output);
    }

    public function test_core_financial_tables_exist_with_expected_columns(): void
    {
        foreach (['payments', 'service_payments', 'expenses', 'purchase_orders', 'staff_payrolls'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing table {$table}");
        }

        $this->assertTrue(Schema::hasColumn('payments', 'transaction_reference'));
        $this->assertTrue(Schema::hasColumn('expenses', 'payment_method'));
        $this->assertTrue(Schema::hasColumn('utility_logs', 'expense_id'));
    }
}
