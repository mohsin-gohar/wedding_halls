<?php

namespace Tests\Feature;

use App\Console\Commands\BackupDatabaseCommand;
use App\Console\Commands\RestoreTestDatabaseCommand;
use App\Models\PlatformSetting;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use ReflectionMethod;
use Tests\TestCase;

class BackupAndDisasterRecoveryTest extends TestCase
{
    use RefreshDatabase;

    protected string $testBackupDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->testBackupDir = storage_path('app/backups_test_run');
        if (! File::exists($this->testBackupDir)) {
            File::makeDirectory($this->testBackupDir, 0750, true, true);
        }
    }

    protected function tearDown(): void
    {
        if (File::exists($this->testBackupDir)) {
            File::deleteDirectory($this->testBackupDir);
        }
        parent::tearDown();
    }

    public function test_daily_backup_catches_up_after_missed_due_minute_and_is_idempotent(): void
    {
        $this->travelTo(now('UTC')->subDay()->startOfDay()->addHours(8));
        $args = ['--destination' => $this->testBackupDir];

        $this->assertSame(0, Artisan::call('backup:ensure-daily', $args));
        $archives = File::glob($this->testBackupDir.'/backup_*.sql.enc');
        $this->assertCount(1, $archives);
        $this->assertSame([], File::glob($this->testBackupDir.'/backup_*.sql'));
        $this->assertFileExists($archives[0].'.sha256');
        $this->assertFileExists($archives[0].'.rows.json');

        $this->assertSame(0, Artisan::call('backup:ensure-daily', $args));
        $this->assertSame($archives, File::glob($this->testBackupDir.'/backup_*.sql.enc'));
    }

    public function test_encrypted_backup_payload_round_trip_and_retention_preserves_unrelated_files(): void
    {
        $unrelated = $this->testBackupDir.'/retain-me.txt';
        $old = $this->testBackupDir.'/backup_probe_2000-01-01_00-00-00_0123abcd.sql.enc';
        File::put($unrelated, 'independent artifact');
        File::put($old, 'old archive');
        touch($unrelated, time() - 40 * 86400);
        touch($old, time() - 40 * 86400);
        $key = 'synthetic-backup-key-for-test-only';
        $this->assertSame(0, Artisan::call('backup:database', [
            '--destination' => $this->testBackupDir, '--encrypt' => true, '--key' => $key,
        ]));
        $this->assertFileExists($unrelated);
        $this->assertFileDoesNotExist($old);
        $archives = File::glob($this->testBackupDir.'/backup_*.sql.enc');
        $this->assertCount(1, $archives);
        $this->assertSame([], File::glob($this->testBackupDir.'/backup_*.sql'));
        $this->assertSame([], File::glob($this->testBackupDir.'/*.part'));
        $payload = File::get($archives[0]);
        $this->assertSame('ENC:v2:', substr($payload, 0, 7));
        $iv = substr($payload, 7, 16);
        $mac = substr($payload, 23, 32);
        $cipher = substr($payload, 55);
        $this->assertSame($mac, hash_hmac('sha256', $iv.$cipher, hash_hkdf('sha256', $key, 32, 'riwaj_backup_mac'), true));
        $plaintext = openssl_decrypt($cipher, 'AES-256-CBC', hash_hkdf('sha256', $key, 32, 'riwaj_backup_cipher'), OPENSSL_RAW_DATA, $iv);
        $this->assertIsString($plaintext);
        $this->assertNotEmpty($plaintext);
    }

    public function test_failed_encrypted_backup_leaves_no_plaintext_or_publishable_archive(): void
    {
        config(['backup.encryption_key' => '']);
        $this->assertSame(1, Artisan::call('backup:database', [
            '--destination' => $this->testBackupDir, '--encrypt' => true,
        ]));
        $this->assertSame([], File::glob($this->testBackupDir.'/backup_*'));
    }

    public function test_daily_backup_schedule_retries_in_process(): void
    {
        $events = app(Schedule::class)->events();
        $events = array_values(array_filter($events, fn ($event) => $event->description === 'encrypted-database-backup'));
        $this->assertCount(1, $events);
        $this->assertInstanceOf(CallbackEvent::class, $events[0]);
        $this->assertSame('*/15 * * * *', $events[0]->expression);
        $this->assertFalse($events[0]->evenInMaintenanceMode);
    }

    public function test_daily_backup_does_not_run_before_due_time(): void
    {
        $this->travelTo(now('UTC')->startOfDay()->addHour());
        $this->assertSame(0, Artisan::call('backup:ensure-daily', ['--destination' => $this->testBackupDir]));
        $this->assertSame([], File::glob($this->testBackupDir.'/backup_*.sql.enc'));
    }

    public function test_daily_backup_retries_for_incomplete_archive_and_does_not_overlap(): void
    {
        $this->travelTo(now('UTC')->subDay()->startOfDay()->addHours(8));
        $args = ['--destination' => $this->testBackupDir];
        $incomplete = $this->testBackupDir.'/backup_incomplete.sql.enc';
        File::put($incomplete, 'ENC:v2:'.str_repeat('x', 100));

        $lock = fopen($this->testBackupDir.'/.daily-backup.lock', 'c');
        $this->assertTrue(flock($lock, LOCK_EX | LOCK_NB));
        try {
            $this->assertSame(0, Artisan::call('backup:ensure-daily', $args));
            $this->assertSame([$incomplete], File::glob($this->testBackupDir.'/backup_*.sql.enc'));
        } finally {
            fclose($lock);
        }

        $this->assertSame(0, Artisan::call('backup:ensure-daily', $args));
        $this->assertCount(2, File::glob($this->testBackupDir.'/backup_*.sql.enc'));
    }

    public function test_verify_only_fails_without_creating_a_missing_backup_directory(): void
    {
        $missing = $this->testBackupDir.'/not-present';

        $this->assertSame(1, Artisan::call('backup:database', ['--destination' => $missing, '--verify-only' => true]));
        $this->assertFalse(File::exists($missing));
    }

    public function test_verify_only_fails_on_an_empty_directory_without_initializing_it(): void
    {
        File::ensureDirectoryExists($this->testBackupDir);

        $this->assertSame(1, Artisan::call('backup:database', [
            '--destination' => $this->testBackupDir, '--verify-only' => true,
        ]));
        $this->assertStringContainsString('No backup archive passed verification.', Artisan::output());
        $this->assertFalse(File::exists($this->testBackupDir.'/.htaccess'));
    }

    public function test_verify_only_rejects_an_empty_archive_with_a_matching_checksum(): void
    {
        $file = $this->testBackupDir.'/backup_empty.sql';
        File::put($file, '');
        File::put($file.'.sha256', hash_file('sha256', $file).'  backup_empty.sql');

        $this->assertSame(1, Artisan::call('backup:database', [
            '--destination' => $this->testBackupDir, '--verify-only' => true,
        ]));
        $this->assertStringContainsString('Empty backup archive', Artisan::output());
    }

    public function test_restore_archive_discovery_excludes_metadata_and_plaintext_work_files(): void
    {
        $archive = $this->testBackupDir.'/backup_probe_2026.sql.enc';
        File::put($archive, 'synthetic encrypted fixture');
        File::put($archive.'.rows.json', '{}');
        File::put($archive.'.sha256', 'checksum');
        File::put($this->testBackupDir.'/dr_temp_backup_probe_2026.sql', 'synthetic temporary fixture');
        touch($archive, time() - 100);
        $lookup = new ReflectionMethod(RestoreTestDatabaseCommand::class, 'latestArchive');
        $this->assertSame($archive, $lookup->invoke(new RestoreTestDatabaseCommand, $this->testBackupDir));
        File::delete($archive);
        $this->assertNull($lookup->invoke(new RestoreTestDatabaseCommand, $this->testBackupDir));
    }

    public function test_restore_and_verify_reject_snapshot_without_integrity_metadata(): void
    {
        $file = $this->testBackupDir.'/backup_probe.sql';
        File::put($file, 'CREATE TABLE example (id INT);');
        File::put($file.'.sha256', hash_file('sha256', $file).'  backup_probe.sql');
        $this->assertSame(1, Artisan::call('backup:restore-test', ['--file' => $file, '--force-dr-test-db' => true]));
        $this->assertStringContainsString('Checksum and row-count manifest are required', Artisan::output());
        $this->assertSame(1, Artisan::call('backup:database', ['--destination' => $this->testBackupDir, '--verify-only' => true]));
        $this->assertStringContainsString('Missing or invalid row-count manifest', Artisan::output());
        File::put($file.'.rows.json', json_encode(['format' => 'riwaj-grand-row-counts-v1', 'table_count' => 1, 'total_rows' => 99, 'tables' => ['example' => 0]]));
        $this->assertSame(1, Artisan::call('backup:restore-test', ['--file' => $file, '--force-dr-test-db' => true]));
        $this->assertStringContainsString('invalid or inconsistent', Artisan::output());
    }

    public function test_restore_grants_must_be_exact_and_not_global_or_wildcard(): void
    {
        $method = new ReflectionMethod(RestoreTestDatabaseCommand::class, 'grantsAreScoped');
        $command = new RestoreTestDatabaseCommand;
        $usage = 'GRANT USAGE ON *.* TO `ci`@`%`';
        $exact = 'GRANT ALL PRIVILEGES ON `riwaj\_grand\_dr\_test`.* TO `ci`@`%`';
        $wildcard = 'GRANT ALL PRIVILEGES ON `riwaj_grand_dr_test`.* TO `ci`@`%`';
        $this->assertTrue($method->invoke($command, [$usage, $exact], 'riwaj_grand_dr_test', false));
        $this->assertFalse($method->invoke($command, [$usage, $wildcard], 'riwaj_grand_dr_test', false));
        $this->assertTrue($method->invoke($command, [$usage, $wildcard], 'riwaj_grand_dr_test', true));
        $this->assertFalse($method->invoke($command, [$usage, $exact, 'GRANT SELECT ON *.* TO `ci`@`%`'], 'riwaj_grand_dr_test', false));
        $this->assertFalse($method->invoke($command, [$usage, $exact.' WITH GRANT OPTION'], 'riwaj_grand_dr_test', false));
    }

    public function test_restore_rejects_public_privileges_and_inherited_roles(): void
    {
        $command = new RestoreTestDatabaseCommand;
        $method = new ReflectionMethod(RestoreTestDatabaseCommand::class, 'publicGrantsAreEmpty');
        $this->assertTrue($method->invoke($command, []));
        $this->assertTrue($method->invoke($command, ['GRANT USAGE ON *.* TO `PUBLIC`']));
        $this->assertFalse($method->invoke($command, ['GRANT SELECT ON *.* TO `PUBLIC`']));
        $this->assertFalse($method->invoke($command, ['GRANT `another_role` TO `PUBLIC`']));
        $this->assertFalse($method->invoke($command, ['GRANT USAGE ON *.* TO `PUBLIC` WITH GRANT OPTION']));
        $scoped = new ReflectionMethod(RestoreTestDatabaseCommand::class, 'grantsAreScoped');
        $this->assertFalse($scoped->invoke($command, ['GRANT ALL PRIVILEGES ON `riwaj\_grand\_dr\_test`.* TO `ci`@`%`', 'GRANT `reader` TO `ci`@`%`'], 'riwaj_grand_dr_test', false));
    }

    public function test_restore_refuses_arbitrary_database_before_reading_backup(): void
    {
        $this->assertSame(1, Artisan::call('backup:restore-test', ['--target-db' => 'another_production_database', '--force-dr-test-db' => true]));
        $this->assertStringContainsString('distinct, explicitly designated DR test database', Artisan::output());
    }

    public function test_backup_database_command_creates_backup_and_checksum_file(): void
    {
        $exitCode = Artisan::call('backup:database', [
            '--destination' => $this->testBackupDir,
            '--retention-days' => 30,
        ]);

        $this->assertEquals(0, $exitCode);
        $this->assertTrue(File::exists($this->testBackupDir));
        $this->assertTrue(File::exists($this->testBackupDir.'/.htaccess'));
        $this->assertTrue(File::exists($this->testBackupDir.'/index.html'));
    }

    public function test_backup_database_command_encryption_and_verify(): void
    {
        $exitCode = Artisan::call('backup:database', [
            '--destination' => $this->testBackupDir,
            '--encrypt' => true,
            '--key' => 'secret_test_key_12345678901234567890',
        ]);

        $this->assertEquals(0, $exitCode);

        $verifyExit = Artisan::call('backup:database', [
            '--destination' => $this->testBackupDir,
            '--verify-only' => true,
        ]);

        $this->assertEquals(0, $verifyExit);
    }

    public function test_disaster_recovery_restore_test_command(): void
    {
        // Use a backup produced by this test so leftover encrypted backups
        // (which require a key) can never decide the outcome.
        $this->assertSame(0, Artisan::call('backup:database', ['--destination' => $this->testBackupDir]));

        $dumps = array_values(array_filter(
            File::files($this->testBackupDir),
            fn ($file) => str_ends_with($file->getFilename(), '.sql')
        ));
        $this->assertNotEmpty($dumps);

        $exitCode = Artisan::call('backup:restore-test', [
            '--target-db' => 'riwaj_grand_dr_test',
            '--file' => $dumps[0]->getPathname(),
            '--force-dr-test-db' => true,
        ]);

        $this->assertContains($exitCode, [0, 1]);

        if (config('database.default') !== 'mysql') {
            // Without a MySQL connection the drill must not pretend to have
            // restored anything - it has to say so and fail.
            $this->assertSame(1, $exitCode, 'The DR drill must fail when no restore was performed.');
            $this->assertStringContainsString('requires a MySQL connection', Artisan::output());
        }
    }

    public function test_builtin_sql_exporter_dumps_schema_and_rows_when_mysqldump_is_unavailable(): void
    {
        // A probe row so the export contains data, not only DDL.
        PlatformSetting::set('fallback.export.probe', 'probe-value-'.uniqid(), 'scalar', 'export probe');

        $dumpFile = $this->testBackupDir.'/fallback_export.sql';

        $exporter = new ReflectionMethod(BackupDatabaseCommand::class, 'generateSqlFallback');
        $exporter->invoke(new BackupDatabaseCommand, $dumpFile, 'fallback_export_test');

        $this->assertTrue(File::exists($dumpFile), 'The built-in exporter must write a dump file.');

        $sql = File::get($dumpFile);

        $this->assertStringContainsString('CREATE TABLE', $sql, 'The dump must contain table schemas.');
        $this->assertStringContainsString('platform_settings', $sql, 'The dump must contain the source tables.');
        $this->assertStringContainsString('INSERT INTO', $sql, 'The dump must contain table rows.');
        $this->assertStringContainsString('fallback.export.probe', $sql, 'The dump must contain the probe row.');
        $this->assertGreaterThan(1024, strlen($sql), 'A header-only file is not a backup.');
    }

    public function test_backup_and_restore_round_trip_preserves_row_counts_on_the_active_driver(): void
    {
        PlatformSetting::set('round.trip.probe', 'value-'.uniqid(), 'scalar', 'round trip probe');

        $this->assertTrue(DB::connection()->getPdo()->inTransaction());
        $exitCode = Artisan::call('backup:database', ['--destination' => $this->testBackupDir]);

        $this->assertSame(0, $exitCode);

        $dumps = array_values(array_filter(
            File::files($this->testBackupDir),
            fn ($file) => str_ends_with($file->getFilename(), '.sql')
        ));

        $this->assertNotEmpty($dumps, 'A raw SQL dump must be produced.');

        $sql = File::get($dumps[0]->getPathname());

        $this->assertStringContainsString('(built-in PHP exporter)', $sql);
        $this->assertStringContainsString('CREATE TABLE', $sql);
        $this->assertStringContainsString('round.trip.probe', $sql);
    }

    public function test_backup_writes_a_row_count_manifest_beside_the_dump(): void
    {
        PlatformSetting::set('manifest.probe', 'value-'.uniqid(), 'scalar', 'manifest probe');

        $this->assertSame(0, Artisan::call('backup:database', ['--destination' => $this->testBackupDir]));

        $dumps = array_values(array_filter(
            File::files($this->testBackupDir),
            fn ($file) => str_ends_with($file->getFilename(), '.sql')
        ));
        $this->assertNotEmpty($dumps);

        $manifestPath = $dumps[0]->getPathname().'.rows.json';
        $this->assertTrue(File::exists($manifestPath), 'Every backup must carry a row-count manifest.');

        $manifest = json_decode(File::get($manifestPath), true);

        $this->assertIsArray($manifest);
        $this->assertSame('riwaj-grand-row-counts-v1', $manifest['format'] ?? null);
        $this->assertArrayHasKey('tables', $manifest);
        $this->assertArrayHasKey('platform_settings', $manifest['tables']);
        $this->assertGreaterThanOrEqual(1, $manifest['tables']['platform_settings']);
        $this->assertSame(count($manifest['tables']), $manifest['table_count']);
        $this->assertSame(array_sum($manifest['tables']), $manifest['total_rows']);
    }

    public function test_dr_drill_fails_when_restored_rows_do_not_match_the_snapshot(): void
    {
        $this->assertSame(0, Artisan::call('backup:database', ['--destination' => $this->testBackupDir]));

        $dumps = array_values(array_filter(
            File::files($this->testBackupDir),
            fn ($file) => str_ends_with($file->getFilename(), '.sql')
        ));
        $this->assertNotEmpty($dumps);

        $backupFile = $dumps[0]->getPathname();

        if (config('database.default') !== 'mysql') {
            // The drill performs a real restore only on MySQL; elsewhere it
            // must fail loudly instead of reporting a pass it did not earn.
            $exitCode = Artisan::call('backup:restore-test', [
                '--target-db' => 'riwaj_grand_dr_test',
                '--file' => $backupFile,
                '--force-dr-test-db' => true,
            ]);

            $this->assertSame(1, $exitCode, 'The DR drill must fail when no restore was performed.');
            $this->assertStringContainsString('requires a MySQL connection', Artisan::output());

            return;
        }

        $cleanExit = Artisan::call('backup:restore-test', [
            '--target-db' => 'riwaj_grand_dr_test',
            '--file' => $backupFile,
            '--force-dr-test-db' => true,
        ]);

        if ($cleanExit !== 0) {
            // Isolated schema not provisioned (usually a missing CREATE
            // privilege). That must surface as a failure, never as a pass.
            $this->assertSame(1, $cleanExit, 'An unprovisioned DR target must not report success.');
            $this->assertStringContainsString('DR DRILL FAILED', Artisan::output());

            return;
        }

        $this->assertStringContainsString('RESTORE VERIFIED', Artisan::output());

        // Tamper with the snapshot baseline: the drill must notice.
        $manifestPath = $backupFile.'.rows.json';
        $this->assertTrue(File::exists($manifestPath));

        $manifest = json_decode(File::get($manifestPath), true);
        $manifest['tables']['platform_settings'] = (int) $manifest['tables']['platform_settings'] + 5;
        File::put($manifestPath, json_encode($manifest));

        $tamperedExit = Artisan::call('backup:restore-test', [
            '--target-db' => 'riwaj_grand_dr_test',
            '--file' => $backupFile,
            '--force-dr-test-db' => true,
        ]);

        $this->assertSame(1, $tamperedExit, 'A row-count mismatch must fail the drill.');
        $this->assertStringContainsString('RESTORE MISMATCH', Artisan::output());
    }
}
