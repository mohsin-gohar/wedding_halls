<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Corrective additive migration: environments that already applied an
        // earlier revision of 2026_12_24_000002 keep -1 = unlimited backfill
        // semantics. Existing per-plan explicit values are never rewritten.
        if (Schema::hasTable('subscription_plans') && Schema::hasColumn('subscription_plans', 'max_branches')) {
            if (DB::getDriverName() === 'mysql') {
                DB::statement('ALTER TABLE subscription_plans MODIFY max_branches INT NOT NULL DEFAULT -1');
            }
        }

        if (Schema::hasTable('subscription_plans') && Schema::hasColumn('subscription_plans', 'max_portfolio_items')) {
            if (DB::getDriverName() === 'mysql') {
                DB::statement('ALTER TABLE subscription_plans MODIFY max_portfolio_items INT NOT NULL DEFAULT -1');
            }
        }
    }

    public function down(): void
    {
        // No-op; never restrict plans retroactively.
    }
};
