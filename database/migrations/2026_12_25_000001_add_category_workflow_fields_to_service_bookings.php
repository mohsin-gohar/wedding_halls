<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Category-specific operations for vendor service bookings.
 * Additive only: existing bookings keep their status/payment columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('service_bookings')) {
            return;
        }

        Schema::table('service_bookings', function (Blueprint $table): void {
            if (! Schema::hasColumn('service_bookings', 'workflow_stage')) {
                $table->string('workflow_stage', 40)->nullable()->after('status');
            }
            if (! Schema::hasColumn('service_bookings', 'assigned_user_id')) {
                $table->foreignId('assigned_user_id')->nullable()->after('workflow_stage')
                    ->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('service_bookings', 'scheduled_at')) {
                $table->timestamp('scheduled_at')->nullable()->after('assigned_user_id');
            }
        });

        try {
            Schema::table('service_bookings', function (Blueprint $table): void {
                $table->index(['tenant_id', 'workflow_stage'], 'service_bookings_tenant_stage_idx');
            });
        } catch (Throwable) {
            // Index already exists (idempotent re-run).
        }
    }

    public function down(): void
    {
        // Additive operational history is retained on rollback.
    }
};
