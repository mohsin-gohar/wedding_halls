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
                if (! Schema::hasColumn('subscription_plans', 'max_employees')) {
                    $table->integer('max_employees')->default(-1); // -1 = unlimited; separate from login/staff accounts
                }
                if (! Schema::hasColumn('subscription_plans', 'max_hall_media')) {
                    $table->integer('max_hall_media')->default(-1); // images + videos across owned halls; -1 unlimited
                }
            });
        }

        if (Schema::hasTable('tenants')) {
            Schema::table('tenants', function (Blueprint $table): void {
                if (! Schema::hasColumn('tenants', 'custom_domain')) {
                    $table->string('custom_domain', 255)->nullable()->unique();
                }
                if (! Schema::hasColumn('tenants', 'custom_domain_verified_at')) {
                    $table->timestamp('custom_domain_verified_at')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        // Additive plan fields retained to preserve historical entitlements.
    }
};
