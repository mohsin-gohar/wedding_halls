<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vendor-driven subscription lifecycle flags (cancellation at period end).
 * Additive only; no subscription value is rewritten.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tenants')) {
            return;
        }

        Schema::table('tenants', function (Blueprint $table): void {
            if (! Schema::hasColumn('tenants', 'cancel_at_period_end')) {
                $table->boolean('cancel_at_period_end')->default(false);
            }
            if (! Schema::hasColumn('tenants', 'cancellation_requested_at')) {
                $table->timestamp('cancellation_requested_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        // Additive lifecycle flags are retained on rollback.
    }
};
