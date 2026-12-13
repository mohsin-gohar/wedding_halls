<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Referral attribution + acquisition reporting.
 *
 * Referrals grant no money, commission, wallet credit or payout. Reward policy
 * remains owner-controlled (`referral.rewards_enabled` is false by default).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('referrals')) {
            Schema::create('referrals', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
                $table->string('code', 32)->unique();
                // ACTIVE | EXPIRED | REVOKED | DISABLED
                $table->string('status', 20)->default('ACTIVE')->index();
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('last_used_at')->nullable();
                $table->unsignedInteger('share_count')->default(0);
                $table->timestamps();
                $table->index(['status', 'expires_at']);
            });
        }

        if (! Schema::hasTable('referral_conversions')) {
            Schema::create('referral_conversions', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->foreignUuid('referral_id')->constrained('referrals')->cascadeOnDelete();
                $table->foreignId('referred_user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
                $table->foreignUuid('referred_tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
                $table->string('conversion_type', 50); // CUSTOMER_REGISTRATION | VENDOR_REGISTRATION | LEAD | BOOKING…
                // PENDING | QUALIFIED | REJECTED | REVERSED
                $table->string('status', 20)->default('PENDING')->index();
                $table->string('source', 50)->default('REFERRAL');
                $table->string('identity_hash', 64)->nullable()->unique();
                $table->json('attribution')->nullable();
                $table->timestamp('converted_at')->nullable();
                $table->timestamp('qualified_at')->nullable();
                $table->timestamp('rejected_at')->nullable();
                $table->text('rejection_reason')->nullable();
                $table->timestamps();
                $table->index(['referral_id', 'status']);
                $table->index('conversion_type');
            });
        }

        if (! Schema::hasTable('lead_attributions')) {
            Schema::create('lead_attributions', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->string('lead_type', 60);
                $table->string('lead_id', 80);
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignUuid('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
                $table->string('source', 80)->nullable();
                $table->string('referral_code', 32)->nullable();
                $table->string('utm_source', 150)->nullable();
                $table->string('utm_medium', 150)->nullable();
                $table->string('utm_campaign', 150)->nullable();
                $table->string('utm_term', 150)->nullable();
                $table->string('utm_content', 150)->nullable();
                $table->string('landing_page', 2048)->nullable();
                $table->string('referrer', 2048)->nullable();
                $table->json('first_touch')->nullable();
                $table->json('last_touch')->nullable();
                $table->timestamp('first_touched_at')->nullable();
                $table->timestamp('last_touched_at')->nullable();
                $table->timestamp('converted_at')->nullable();
                $table->timestamps();
                $table->unique(['lead_type', 'lead_id'], 'lead_attributions_lead_unique');
                $table->index('referral_code');
                $table->index('utm_source');
                $table->index('utm_medium');
                $table->index('utm_campaign');
                $table->index(['lead_type', 'created_at']);
                $table->index(['tenant_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_attributions');
        Schema::dropIfExists('referral_conversions');
        Schema::dropIfExists('referrals');
    }
};
