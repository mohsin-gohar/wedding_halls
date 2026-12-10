<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('subscription_plans')) {
            Schema::table('subscription_plans', function (Blueprint $table): void {
                if (! Schema::hasColumn('subscription_plans', 'commission_rate')) {
                    // Percentage commission on successful bookings, e.g. 20.00 = 20%.
                    // NULL falls back to per-tenant / per-category / global configuration.
                    $table->decimal('commission_rate', 5, 2)->nullable();
                }

                if (! Schema::hasColumn('subscription_plans', 'max_branches')) {
                    // -1 = unlimited. Additive backfill keeps existing plans unrestricted.
                    $table->integer('max_branches')->default(-1);
                }

                if (! Schema::hasColumn('subscription_plans', 'max_portfolio_items')) {
                    // -1 = unlimited. Additive backfill keeps existing plans unrestricted.
                    $table->integer('max_portfolio_items')->default(-1);
                }

                if (! Schema::hasColumn('subscription_plans', 'support_level')) {
                    $table->string('support_level', 50)->default('community');
                }
            });
        }

        if (Schema::hasTable('tenants') && ! Schema::hasColumn('tenants', 'commission_rate_override')) {
            Schema::table('tenants', function (Blueprint $table): void {
                // When true, tenants.commission_rate takes precedence over plan /
                // category / booking-type commission configuration for this business.
                $table->boolean('commission_rate_override')->default(false);
            });
        }
    }

    public function down(): void
    {
        // Additive columns are retained on rollback; no commercial configuration is destroyed.
    }
};
