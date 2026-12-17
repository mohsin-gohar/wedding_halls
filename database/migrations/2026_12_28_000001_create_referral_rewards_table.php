<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Durable idempotency + audit record for config-gated referral rewards.
 *
 * Money is never stored here: the reward credits the referrer's existing
 * primary vendor wallet and is linked to the resulting wallet_transactions
 * row. The unique conversion_id makes reward issuance idempotent. This
 * migration only adds a new table; it rewrites no existing data.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('referral_rewards')) {
            return;
        }

        Schema::create('referral_rewards', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('conversion_id')->unique()->constrained('referral_conversions')->cascadeOnDelete();
            $table->foreignUuid('referral_id')->constrained('referrals')->cascadeOnDelete();
            $table->foreignId('referrer_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('referred_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->foreignId('vendor_wallet_id')->nullable()->constrained('vendor_wallets')->nullOnDelete();
            $table->foreignUuid('wallet_transaction_id')->nullable()->constrained('wallet_transactions')->nullOnDelete();
            $table->string('type', 20)->default('FIXED');
            $table->decimal('amount', 12, 2);
            $table->string('status', 20)->default('ISSUED');
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index(['referrer_user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('referral_rewards');
    }
};
