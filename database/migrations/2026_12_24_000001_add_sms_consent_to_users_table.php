<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Record explicit SMS consent (F23).
 *
 * SMS is an opt-in channel: a null `sms_consent_at` means the user never agreed
 * to receive text messages, so nothing may be sent even when the legacy
 * `sms_notifications_enabled` flag is set.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users') || Schema::hasColumn('users', 'sms_consent_at')) {
            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('sms_consent_at')->nullable()->after('sms_notifications_enabled');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'sms_consent_at')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('sms_consent_at');
            });
        }
    }
};
