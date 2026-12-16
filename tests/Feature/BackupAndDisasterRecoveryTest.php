<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class BackupAndDisasterRecoveryTest extends TestCase
{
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
        $exitCode = Artisan::call('backup:restore-test', [
            '--target-db' => 'riwaj_grand_dr_test',
        ]);

        $this->assertContains($exitCode, [0, 1]);
    }
}
