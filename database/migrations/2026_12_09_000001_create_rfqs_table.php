<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * RFQ schema reconciliation.
 *
 * The canonical `rfqs` table is created by
 * 2026_11_20_000009_create_rfq_contract_dispatch (legacy core: client_id,
 * tenant_id, budget_range, requirements, status, preferences) and extended
 * by 2026_12_01_000003 (vendor_category_id, title, event_date, city,
 * guest_count; rfq_targets).
 *
 * An earlier revision of this file unconditionally re-created `rfqs`, which
 * conflicts with those migrations on a fresh database. This revision is
 * additive only: it never drops, renames or rewrites existing columns or
 * rows, and it is a no-op for any table that already has the columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('rfqs')) {
            // Defensive only: in the normal migration order the legacy
            // migration has already created the table.
            Schema::create('rfqs', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('client_id')->constrained('users')->cascadeOnDelete();
                $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->foreignId('vendor_category_id')->nullable()->constrained('vendor_categories')->nullOnDelete();
                $table->string('title', 150)->nullable();
                $table->date('event_date')->nullable();
                $table->string('city', 80)->nullable();
                $table->unsignedInteger('guest_count')->nullable();
                $table->text('budget_range')->nullable();
                $table->text('requirements')->nullable();
                $table->string('status', 20)->default('OPEN');
                $table->json('preferences')->nullable();
                $table->unsignedInteger('response_deadline_days')->default(7);
                $table->timestamps();
                $table->index(['tenant_id', 'status']);
                $table->index(['client_id', 'status']);
            });
        } else {
            Schema::table('rfqs', function (Blueprint $table): void {
                if (! Schema::hasColumn('rfqs', 'response_deadline_days')) {
                    $table->unsignedInteger('response_deadline_days')->default(7);
                }

                if (! Schema::hasColumn('rfqs', 'awarded_bid_id') && Schema::hasTable('rfq_bids')) {
                    // Single-award mutex: the RFQ row itself records the award.
                    $table->foreignId('awarded_bid_id')->nullable()
                        ->constrained('rfq_bids')->nullOnDelete();
                }
            });
        }

        // Extend the status enum additively (existing values and rows kept) so
        // the DRAFT -> OPEN -> AWARDED/CLOSED/CANCELLED lifecycle is coherent.
        if (DB::getDriverName() === 'mysql' && Schema::hasColumn('rfqs', 'status')) {
            $column = DB::selectOne(
                "SELECT COLUMN_TYPE FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rfqs' AND COLUMN_NAME = 'status'"
            );
            $type = (string) ($column->COLUMN_TYPE ?? '');

            if (str_starts_with(strtolower($type), 'enum(')) {
                preg_match_all("/'([^']+)'/", $type, $matches);
                $existing = $matches[1] ?? [];
                $wanted = ['DRAFT', 'OPEN', 'PUBLISHED', 'CLOSED', 'AWARDED', 'CANCELLED'];
                $final = array_values(array_unique(array_merge($existing, $wanted)));
                $enumSql = "ENUM('".implode("','", array_map(
                    static fn (string $value): string => str_replace("'", "''", $value),
                    $final
                ))."')";
                $default = in_array('OPEN', $final, true) ? 'OPEN' : $final[0];

                DB::statement("ALTER TABLE rfqs MODIFY status {$enumSql} NOT NULL DEFAULT '{$default}'");
            }
        }

        // Defensive: the bid and target tables are canonical elsewhere.
        if (! Schema::hasTable('rfq_bids')) {
            Schema::create('rfq_bids', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('rfq_id')->constrained('rfqs')->cascadeOnDelete();
                $table->foreignId('vendor_id')->constrained('users')->cascadeOnDelete();
                $table->decimal('bid_amount', 12, 2);
                $table->text('proposal');
                $table->enum('status', ['PENDING', 'ACCEPTED', 'REJECTED', 'AWARDED'])->default('PENDING');
                $table->timestamps();
                $table->index(['rfq_id', 'status']);
                $table->index(['vendor_id', 'rfq_id']);
            });
        }

        if (! Schema::hasTable('rfq_targets')) {
            Schema::create('rfq_targets', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->foreignId('rfq_id')->constrained('rfqs')->cascadeOnDelete();
                $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->timestamp('viewed_at')->nullable();
                $table->timestamps();
                $table->unique(['rfq_id', 'tenant_id']);
            });
        }
    }

    public function down(): void
    {
        // Additive reconciliation is retained on rollback; no RFQ data is destroyed.
    }
};
