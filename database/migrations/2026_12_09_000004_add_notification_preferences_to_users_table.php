<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'email_notifications_enabled')) {
                $table->boolean('email_notifications_enabled')->default(true)->after('status');
            }

            if (! Schema::hasColumn('users', 'sms_notifications_enabled')) {
                $table->boolean('sms_notifications_enabled')->default(false)->after('email_notifications_enabled');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        // Upgraded sites already own these columns through the original
        // migration. Rolling back this renamed entry must not erase them.
        $migrationTable = config('database.migrations.table', 'migrations');
        if (Schema::hasTable($migrationTable) && DB::table($migrationTable)
            ->where('migration', '2026_12_09_000001_add_notification_preferences_to_users_table')
            ->exists()) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'sms_notifications_enabled')) {
                $table->dropColumn('sms_notifications_enabled');
            }

            if (Schema::hasColumn('users', 'email_notifications_enabled')) {
                $table->dropColumn('email_notifications_enabled');
            }
        });
    }
};
