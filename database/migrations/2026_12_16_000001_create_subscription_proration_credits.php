<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive, opt-in ledger for subscription proration credits.
 *
 * No existing table or money value is rewritten. The ledger is only populated
 * when subscription.proration.enabled is explicitly turned on, so a fresh or
 * existing installation is unaffected by this migration alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Idempotent: safe to re-run against a database that already has it.
        if (Schema::hasTable('subscription_proration_credits')) {
            return;
        }

        Schema::create('subscription_proration_credits', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->string('ledger_key', 64)->unique();
            $table->foreignUuid('subscription_payment_id')->nullable()->constrained('subscription_payments')->nullOnDelete();
            $table->foreignId('from_plan_id')->nullable()->constrained('subscription_plans')->nullOnDelete();
            $table->string('from_billing_cycle', 20)->nullable();
            $table->timestamp('old_period_start')->nullable();
            $table->timestamp('old_period_end')->nullable();
            $table->timestamp('new_period_start')->nullable();
            $table->timestamp('new_period_end')->nullable();
            $table->unsignedBigInteger('rate_minor')->default(0);
            $table->unsignedBigInteger('credit_minor')->default(0);
            $table->decimal('credit', 12, 2)->default(0.00);
            $table->json('policy')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        // Purely additive ledger: rollback drops only opt-in proration records,
        // never existing subscriptions, payments or history.
        Schema::dropIfExists('subscription_proration_credits');
    }
};
