<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Additive subscription lifecycle persistence. Existing PENDING/APPROVED/
 * REJECTED `subscription_payments.status` values remain authoritative for
 * backwards compatibility; richer lifecycle state is recorded separately.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('subscription_payments')) {
            Schema::table('subscription_payments', function (Blueprint $table): void {
                if (! Schema::hasColumn('subscription_payments', 'lifecycle_state')) {
                    $table->string('lifecycle_state', 40)->default('PAYMENT_PENDING')->index()->after('status');
                }
                if (! Schema::hasColumn('subscription_payments', 'change_type')) {
                    $table->string('change_type', 40)->nullable()->after('lifecycle_state'); // RENEWAL | UPGRADE | DOWNGRADE | PLAN_CHANGE
                }
                if (! Schema::hasColumn('subscription_payments', 'requested_at')) {
                    $table->timestamp('requested_at')->nullable()->after('approved_at');
                }
                if (! Schema::hasColumn('subscription_payments', 'rejected_at')) {
                    $table->timestamp('rejected_at')->nullable()->after('requested_at');
                }
                if (! Schema::hasColumn('subscription_payments', 'applied_at')) {
                    $table->timestamp('applied_at')->nullable()->after('rejected_at');
                }
                if (! Schema::hasColumn('subscription_payments', 'effective_at')) {
                    $table->timestamp('effective_at')->nullable()->after('applied_at');
                }
                if (! Schema::hasColumn('subscription_payments', 'requested_effective_at')) {
                    $table->timestamp('requested_effective_at')->nullable()->after('effective_at');
                }
                if (! Schema::hasColumn('subscription_payments', 'approved_effective_at')) {
                    $table->timestamp('approved_effective_at')->nullable()->after('requested_effective_at');
                }
                if (! Schema::hasColumn('subscription_payments', 'previous_subscription_plan_id')) {
                    $table->foreignId('previous_subscription_plan_id')->nullable()->after('subscription_plan_id')->constrained('subscription_plans')->nullOnDelete();
                }
            });

            // Backfill ledger metadata only; never alter historical money/status.
            DB::table('subscription_payments')->whereNull('requested_at')->update(['requested_at' => DB::raw('created_at')]);
            DB::table('subscription_payments')->where('status', 'APPROVED')->whereNull('applied_at')->update(['applied_at' => DB::raw('COALESCE(approved_at, updated_at)')]);
            DB::table('subscription_payments')->where('status', 'APPROVED')->whereNull('effective_at')->update(['effective_at' => DB::raw('applied_at')]);
            DB::table('subscription_payments')->where('status', 'APPROVED')->whereNull('approved_effective_at')->update(['approved_effective_at' => DB::raw('effective_at')]);
            DB::table('subscription_payments')->where('status', 'APPROVED')->update(['lifecycle_state' => 'PLAN_CHANGE_APPLIED']);
            DB::table('subscription_payments')->where('status', 'REJECTED')->update(['lifecycle_state' => 'PAYMENT_REJECTED']);
        }

        if (! Schema::hasTable('subscription_history')) {
            Schema::create('subscription_history', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->foreignUuid('subscription_payment_id')->nullable()->constrained('subscription_payments')->nullOnDelete();
                $table->string('event', 60); // UPGRADE_REQUESTED / PAYMENT_PENDING / RENEWAL_REQUESTED / PAYMENT_APPROVED / PLAN_CHANGE_APPLIED…
                $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('from_plan_id')->nullable()->constrained('subscription_plans')->nullOnDelete();
                $table->foreignId('to_plan_id')->nullable()->constrained('subscription_plans')->nullOnDelete();
                $table->string('from_plan_name', 100)->nullable();
                $table->string('to_plan_name', 100)->nullable();
                $table->string('from_billing_cycle', 20)->nullable();
                $table->string('to_billing_cycle', 20)->nullable();
                $table->string('from_status', 30)->nullable();
                $table->string('to_status', 30)->nullable();
                $table->timestamp('previous_expires_at')->nullable();
                $table->timestamp('new_expires_at')->nullable();
                $table->timestamp('effective_at')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamp('occurred_at')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->index(['tenant_id', 'occurred_at']);
                $table->index('subscription_payment_id');
                $table->index('event');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_history');
        // Additive lifecycle columns on shared financial records are retained on
        // rollback to protect historical evidence. Fresh rebuilds drop tables.
    }
};
