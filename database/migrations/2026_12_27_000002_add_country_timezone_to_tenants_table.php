<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Worldwide free-launch: add country and timezone columns to tenants so each
 * vendor business can declare its own localization context. These columns are
 * data only — they do not infer tax, legal, or payment rules.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            if (! Schema::hasColumn('tenants', 'country')) {
                $table->string('country', 2)->nullable()->after('address');
            }
            if (! Schema::hasColumn('tenants', 'timezone')) {
                $table->string('timezone', 64)->nullable()->after('country');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            if (Schema::hasColumn('tenants', 'timezone')) {
                $table->dropColumn('timezone');
            }
            if (Schema::hasColumn('tenants', 'country')) {
                $table->dropColumn('country');
            }
        });
    }
};
