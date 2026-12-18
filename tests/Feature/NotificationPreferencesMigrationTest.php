<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NotificationPreferencesMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_rolling_back_renamed_migration_preserves_existing_preferences(): void
    {
        $user = User::factory()->create([
            'email_notifications_enabled' => false,
            'sms_notifications_enabled' => true,
        ]);
        DB::table('migrations')->insert([
            'migration' => '2026_12_09_000001_add_notification_preferences_to_users_table',
            'batch' => 1,
        ]);

        $migration = require database_path('migrations/2026_12_09_000004_add_notification_preferences_to_users_table.php');
        $migration->up();
        $migration->down();

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'email_notifications_enabled' => false,
            'sms_notifications_enabled' => true,
        ]);
    }
}
