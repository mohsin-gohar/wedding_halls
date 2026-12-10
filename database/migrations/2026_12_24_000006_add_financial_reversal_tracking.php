<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Financial-integrity follow-up:
 *  - service-booking commission reversal tracking (append-only cumulative),
 *  - commission-collection reversal metadata,
 *  - tenant-scoped uniqueness for commission cash references.
 *
 * Additive only; no historical value is rewritten.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('service_bookings') && ! Schema::hasColumn('service_bookings', 'commission_reversed_amount')) {
            Schema::table('service_bookings', function (Blueprint $table): void {
                $table->decimal('commission_reversed_amount', 12, 2)->default(0)->after('commission_amount');
            });
        }

        if (Schema::hasTable('commission_collections')) {
            Schema::table('commission_collections', function (Blueprint $table): void {
                if (! Schema::hasColumn('commission_collections', 'reversed_at')) {
                    $table->timestamp('reversed_at')->nullable();
                }
                if (! Schema::hasColumn('commission_collections', 'reversed_by_user_id')) {
                    $table->foreignId('reversed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn('commission_collections', 'reversal_reason')) {
                    $table->string('reversal_reason', 255)->nullable();
                }
            });

            // Tenant-scoped uniqueness for cash references. MySQL allows many
            // NULLs in a unique index, so unreferenced receipts stay allowed.
            // Added only when existing data is clean (never deletes duplicates).
            $duplicates = DB::table('commission_collections')
                ->select('tenant_id', 'transaction_reference', DB::raw('COUNT(*) as aggregate'))
                ->whereNotNull('transaction_reference')
                ->groupBy('tenant_id', 'transaction_reference')
                ->having('aggregate', '>', 1)
                ->count();

            if ($duplicates === 0) {
                $indexes = collect(DB::select('SHOW INDEX FROM commission_collections'))
                    ->pluck('Key_name')->unique()->all();

                if (! in_array('commission_collections_tenant_reference_unique', $indexes, true)) {
                    Schema::table('commission_collections', function (Blueprint $table): void {
                        $table->unique(['tenant_id', 'transaction_reference'], 'commission_collections_tenant_reference_unique');
                    });
                }
            }
        }
    }

    public function down(): void
    {
        // Additive financial history is retained on rollback.
    }
};
