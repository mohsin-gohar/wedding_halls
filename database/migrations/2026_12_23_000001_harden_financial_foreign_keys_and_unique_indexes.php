<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Harden remaining financial foreign keys to restrictOnDelete and add unique
 * indexes for booking/PO references.
 *
 * - Changes cascade deletes on critical financial tables to restrict so history
 *   cannot be destroyed by deleting a parent record.
 * - Adds unique (tenant_id, po_number) on purchase_orders and unique
 *   (tenant_id, booking_reference) on bookings only when no duplicates exist.
 * - Duplicate business references stop the migration for manual review; this
 *   migration never rewrites an existing PO number or booking reference.
 * - All operations are protective; existing rows are preserved.
 *
 * This migration is intended for staging rehearsal first. It does not touch
 * production data. It is irreversible for data-safety reasons.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->hardenPurchaseOrderReferences();
        $this->hardenBookingReferences();
        $this->restrictFinancialForeignKeys();
    }

    public function down(): void
    {
        // Intentionally irreversible for data-safety reasons, matching the
        // pattern of 2026_12_10_000001_cash_only_financial_integrity.
    }

    private function hardenPurchaseOrderReferences(): void
    {
        if (! Schema::hasTable('purchase_orders')) {
            return;
        }

        $duplicates = DB::table('purchase_orders')
            ->select('tenant_id', 'po_number')
            ->groupBy('tenant_id', 'po_number')
            ->havingRaw('COUNT(*) > 1')
            ->limit(5)
            ->get();

        if ($duplicates->isNotEmpty()) {
            throw new RuntimeException(
                'Cannot enforce unique purchase-order numbers: duplicate tenant/PO references exist. '
                .'Resolve the listed legacy duplicates in a reviewed maintenance operation, then rerun migrations. '
                .'Sample: '.json_encode($duplicates->toArray(), JSON_THROW_ON_ERROR)
            );
        }

        Schema::table('purchase_orders', function (Blueprint $table): void {
            if (! Schema::hasIndex('purchase_orders', 'purchase_orders_tenant_po_unique')) {
                $table->unique(['tenant_id', 'po_number'], 'purchase_orders_tenant_po_unique');
            }
        });
    }

    private function hardenBookingReferences(): void
    {
        if (! Schema::hasTable('bookings') || ! Schema::hasColumn('bookings', 'booking_reference')) {
            return;
        }

        $duplicates = DB::table('bookings')
            ->select('tenant_id', 'booking_reference')
            ->whereNotNull('booking_reference')
            ->groupBy('tenant_id', 'booking_reference')
            ->havingRaw('COUNT(*) > 1')
            ->limit(5)
            ->get();

        if ($duplicates->isNotEmpty()) {
            throw new RuntimeException(
                'Cannot enforce unique booking references: duplicate tenant/booking references exist. '
                .'Resolve the listed legacy duplicates in a reviewed maintenance operation, then rerun migrations. '
                .'Sample: '.json_encode($duplicates->toArray(), JSON_THROW_ON_ERROR)
            );
        }

        Schema::table('bookings', function (Blueprint $table): void {
            if (! Schema::hasIndex('bookings', 'bookings_tenant_reference_unique')) {
                $table->unique(['tenant_id', 'booking_reference'], 'bookings_tenant_reference_unique');
            }
        });
    }

    private function restrictFinancialForeignKeys(): void
    {
        // Named foreign keys cannot be dropped/re-added in-place on SQLite, and
        // the primary table migrations already declare these constraints. This
        // hardening step is MySQL-specific (staging/production); skipping it on
        // SQLite keeps portable in-memory test databases working.
        if (Schema::getConnection()->getDriverName() !== 'mysql') {
            return;
        }

        $constraints = [
            ['expenses', 'tenant_id', 'tenants'],
            ['staff_payrolls', 'tenant_id', 'tenants'],
            ['purchase_orders', 'tenant_id', 'tenants'],
            ['payments', 'tenant_id', 'tenants'],
            ['payments', 'booking_id', 'bookings'],
            ['subscription_payments', 'tenant_id', 'tenants'],
            ['audit_logs', 'tenant_id', 'tenants'],
            ['service_bookings', 'tenant_id', 'tenants'],
            ['service_bookings', 'customer_id', 'users'],
            ['service_payments', 'tenant_id', 'tenants'],
            ['service_payments', 'service_booking_id', 'service_bookings'],
            ['service_payments', 'customer_id', 'users'],
            ['vendor_payouts', 'tenant_id', 'tenants'],
            ['wallet_transactions', 'tenant_id', 'tenants'],
        ];

        foreach ($constraints as [$table, $column, $ref]) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, $column)) {
                $this->restrictForeignKey($table, $column, $ref);
            }
        }
    }

    private function restrictForeignKey(string $table, string $column, string $referenceTable): void
    {
        $constraint = "{$table}_{$column}_foreign";

        if ($this->foreignKeyExists($table, $constraint)) {
            Schema::table($table, function (Blueprint $blueprint) use ($column, $referenceTable, $constraint): void {
                $blueprint->dropForeign($constraint);
                $blueprint->foreign($column)
                    ->references('id')
                    ->on($referenceTable)
                    ->restrictOnDelete();
            });

            return;
        }

        // No existing constraint: create the protective foreign key instead of
        // silently skipping it (F20). Orphaned rows now surface as a loud
        // migration failure rather than an unprotected column.
        Schema::table($table, function (Blueprint $blueprint) use ($column, $referenceTable): void {
            $blueprint->foreign($column)
                ->references('id')
                ->on($referenceTable)
                ->restrictOnDelete();
        });
    }

    private function foreignKeyExists(string $table, string $constraint): bool
    {
        try {
            $driver = Schema::getConnection()->getDriverName();
            if ($driver !== 'mysql') {
                return collect(Schema::getForeignKeys($table))
                    ->contains(fn (array $foreignKey): bool => ($foreignKey['name'] ?? null) === $constraint);
            }

            $result = DB::select(
                'SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ? AND CONSTRAINT_TYPE = ?',
                [$table, $constraint, 'FOREIGN KEY']
            );

            return count($result) > 0;
        } catch (Throwable $e) {
            // Never fail silently: report and let the caller create the
            // constraint so protection is not skipped unnoticed.
            Log::warning('Foreign-key existence check failed; attempting to create the constraint.', [
                'table' => $table,
                'constraint' => $constraint,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }
};
