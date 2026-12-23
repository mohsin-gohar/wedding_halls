<?php

namespace Tests\Feature;

use App\Console\Commands\BackupDatabaseCommand;
use App\Models\PlatformSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ReleaseAuditRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_notification_preferences_survive_renamed_migration_rollback(): void
    {
        $this->seed();
        $id = DB::table('users')->value('id');
        $this->assertNotNull($id);
        DB::table('users')->where('id', $id)->update([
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

        $this->assertTrue(Schema::hasColumn('users', 'email_notifications_enabled'));
        $this->assertTrue(Schema::hasColumn('users', 'sms_notifications_enabled'));
        $this->assertDatabaseHas('users', [
            'id' => $id, 'email_notifications_enabled' => false, 'sms_notifications_enabled' => true,
        ]);
    }

    public function test_latest_restore_ignores_manifest_and_old_plaintext_dr_temporary_files(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('This fixture verifies the pre-import SQLite guard.');
        }

        $original = storage_path();
        $root = $original.'/framework/testing/restore-audit-'.bin2hex(random_bytes(6));
        try {
            File::makeDirectory($root.'/app/backups', 0700, true);
            $this->app->useStoragePath($root);
            $file = storage_path('app/backups/backup_fixture_2026-12-23_00-00-00.sql');
            File::put($file, '-- synthetic payload');
            File::put($file.'.sha256', hash_file('sha256', $file));
            File::put($file.'.rows.json', '{}');
            File::put(storage_path('app/backups/dr_temp_old.sql'), '-- old temp');
            touch($file, time() - 20);

            $this->assertSame(1, Artisan::call('backup:restore-test'));
            $output = Artisan::output();
            $this->assertStringContainsString('backup_fixture_2026-12-23_00-00-00.sql', $output);
            $this->assertStringNotContainsString('backup_fixture_2026-12-23_00-00-00.sql.rows.json', $output);
            $this->assertStringNotContainsString('dr_temp_old.sql', $output);
            $this->assertStringContainsString('requires a MySQL connection', $output);
        } finally {
            $this->app->useStoragePath($original);
            File::deleteDirectory($root);
        }
    }

    public function test_failed_encrypted_restore_does_not_write_plaintext_to_disk(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('This fixture verifies the pre-import SQLite guard.');
        }

        $original = storage_path();
        $root = $original.'/framework/testing/restore-encrypted-'.bin2hex(random_bytes(6));
        try {
            File::makeDirectory($root.'/app/backups', 0700, true);
            $this->app->useStoragePath($root);
            $key = 'disposable-test-key';
            $iv = random_bytes(16);
            $cipher = openssl_encrypt('-- fixture', 'AES-256-CBC', hash_hkdf('sha256', $key, 32, 'riwaj_backup_cipher'), OPENSSL_RAW_DATA, $iv);
            $mac = hash_hmac('sha256', $iv.$cipher, hash_hkdf('sha256', $key, 32, 'riwaj_backup_mac'), true);
            $file = storage_path('app/backups/backup_fixture_2026-12-23_00-00-00.sql.enc');
            File::put($file, 'ENC:v2:'.$iv.$mac.$cipher);
            File::put($file.'.sha256', hash_file('sha256', $file));

            $this->assertSame(1, Artisan::call('backup:restore-test', ['--file' => $file, '--key' => $key]));
            $this->assertStringContainsString('requires a MySQL connection', Artisan::output());
            $this->assertFalse(File::exists(storage_path('app/backups/dr_temp_backup_fixture_2026-12-23_00-00-00.sql')));
            $this->assertCount(2, File::files(storage_path('app/backups')));
        } finally {
            $this->app->useStoragePath($original);
            File::deleteDirectory($root);
        }
    }

    public function test_restore_rejects_backup_without_checksum(): void
    {
        $dir = storage_path('framework/testing/restore-checksum-'.bin2hex(random_bytes(6)));
        try {
            File::makeDirectory($dir, 0700, true);
            $file = $dir.'/backup_fixture_2026-12-23_00-00-00.sql';
            File::put($file, '-- fixture');
            $this->assertSame(1, Artisan::call('backup:restore-test', ['--file' => $file]));
            $this->assertStringContainsString('No checksum file found', Artisan::output());
        } finally {
            File::deleteDirectory($dir);
        }
    }

    public function test_manifest_counts_exported_rows_not_a_later_live_query(): void
    {
        $dir = storage_path('framework/testing/snapshot-audit-'.bin2hex(random_bytes(6)));
        try {
            File::makeDirectory($dir, 0700, true);
            $command = new BackupDatabaseCommand;
            $exporter = new \ReflectionMethod($command, 'generateSqlFallback');
            $counts = new \ReflectionProperty($command, 'dumpRowCounts');
            PlatformSetting::set('audit.snapshot.before', 'fixture', 'scalar', 'before');
            $dump = $dir.'/snapshot.sql';
            $this->assertTrue($exporter->invoke($command, $dump, 'fixture'));
            $snapshot = $counts->getValue($command);
            PlatformSetting::set('audit.snapshot.after', 'fixture', 'scalar', 'after');
            $this->assertSame($snapshot['platform_settings'] + 1, DB::table('platform_settings')->count());
            $this->assertStringContainsString('audit.snapshot.before', File::get($dump));
            $this->assertStringNotContainsString('audit.snapshot.after', File::get($dump));
            $manifest = new \ReflectionMethod($command, 'writeRowCountManifest');
            $manifest->invoke($command, $dump, DB::connection()->getDriverName(), $snapshot);
            $this->assertSame($snapshot, json_decode(File::get($dump.'.rows.json'), true)['tables']);
        } finally {
            File::deleteDirectory($dir);
        }
    }

    public function test_native_single_row_dump_count_parser_includes_empty_tables(): void
    {
        $dir = storage_path('framework/testing/native-parser-'.bin2hex(random_bytes(6)));
        try {
            File::makeDirectory($dir, 0700, true);
            $file = $dir.'/fixture.sql';
            File::put($file, "CREATE TABLE `empty_table` (\n  `id` int\n);\nCREATE TABLE `bookings` (\n  `id` int\n);\nINSERT INTO `bookings` VALUES (1);\nINSERT INTO `bookings` VALUES (2);\n");
            $parser = new \ReflectionMethod(BackupDatabaseCommand::class, 'countNativeDumpRows');
            $this->assertSame(['empty_table' => 0, 'bookings' => 2], $parser->invoke(new BackupDatabaseCommand, $file));
        } finally {
            File::deleteDirectory($dir);
        }
    }
}
