<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ProductionBackupEncryptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_production_manual_backup_encrypts_even_without_encrypt_flag(): void
    {
        $dir = sys_get_temp_dir().'/riwaj-production-backup-'.bin2hex(random_bytes(8));
        $original = $this->app->environment();

        try {
            $this->app->instance('env', 'production');
            config(['backup.encryption_enabled' => false, 'backup.encryption_key' => 'isolated-only-backup-key']);
            $this->artisan('backup:database', ['--destination' => $dir])->assertExitCode(0);

            $this->assertSame([], glob($dir.'/*.sql'));
            $archives = glob($dir.'/*.sql.enc');
            $this->assertCount(1, $archives);
            $this->assertStringStartsWith('ENC:v2:', File::get($archives[0]));
            $this->assertFileExists($archives[0].'.sha256');
            $this->assertFileExists($archives[0].'.rows.json');
            $this->artisan('backup:database', ['--destination' => $dir, '--verify-only' => true])->assertExitCode(0);
        } finally {
            $this->app->instance('env', $original);
            File::deleteDirectory($dir);
        }
    }

    public function test_manual_encrypted_backup_is_private_under_permissive_umask(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('POSIX permission bits are required.');
        }

        $dir = sys_get_temp_dir().'/riwaj-private-backup-'.bin2hex(random_bytes(8));
        $previousMask = umask(0022);

        try {
            config(['backup.encryption_key' => 'isolated-only-backup-key']);
            $this->artisan('backup:database', ['--destination' => $dir, '--encrypt' => true])->assertExitCode(0);
            $this->assertSame(0022, umask());
            $this->assertSame(0700, fileperms($dir) & 0777);
            $archives = glob($dir.'/*.sql.enc');
            $this->assertCount(1, $archives);
            foreach ([$archives[0], $archives[0].'.sha256', $archives[0].'.rows.json'] as $path) {
                clearstatcache(true, $path);
                $this->assertSame(0600, fileperms($path) & 0777);
            }
            $this->assertSame([], glob($dir.'/*.part'));
            $this->artisan('backup:database', ['--destination' => $dir, '--verify-only' => true])->assertExitCode(0);
            $this->assertSame(0022, umask());
        } finally {
            umask($previousMask);
            File::deleteDirectory($dir);
        }
    }

    public function test_daily_backup_directory_lock_and_artifacts_are_private(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('POSIX permission bits are required.');
        }

        $dir = sys_get_temp_dir().'/riwaj-private-daily-'.bin2hex(random_bytes(8));
        $previousMask = umask(0022);

        try {
            $this->travelTo(now('UTC')->subDay()->startOfDay()->addHours(8));
            config(['backup.encryption_key' => 'isolated-only-backup-key']);
            $this->artisan('backup:ensure-daily', ['--destination' => $dir])->assertExitCode(0);
            $this->assertSame(0022, umask());
            $this->assertSame(0700, fileperms($dir) & 0777);
            $archives = glob($dir.'/*.sql.enc');
            $this->assertCount(1, $archives);
            foreach ([$archives[0], $archives[0].'.sha256', $archives[0].'.rows.json', $dir.'/.daily-backup.lock'] as $path) {
                clearstatcache(true, $path);
                $this->assertSame(0600, fileperms($path) & 0777);
            }

            $this->artisan('backup:ensure-daily', ['--destination' => $dir])->assertExitCode(0);
            $this->assertSame($archives, glob($dir.'/*.sql.enc'));
            $this->assertSame(0022, umask());
        } finally {
            $this->travelBack();
            umask($previousMask);
            File::deleteDirectory($dir);
        }
    }

    public function test_failed_backup_restores_caller_umask_without_partial_archive(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('POSIX permission bits are required.');
        }

        $dir = sys_get_temp_dir().'/riwaj-private-failure-'.bin2hex(random_bytes(8));
        $previousMask = umask(0022);

        try {
            config(['backup.encryption_key' => '']);
            $this->artisan('backup:database', ['--destination' => $dir, '--encrypt' => true])->assertExitCode(1);
            $this->assertSame(0022, umask());
            $this->assertSame([], glob($dir.'/backup_*'));
        } finally {
            umask($previousMask);
            File::deleteDirectory($dir);
        }
    }

    public function test_production_verification_refuses_unencrypted_archive_even_with_valid_sidecars(): void
    {
        $dir = sys_get_temp_dir().'/riwaj-plaintext-fixture-'.bin2hex(random_bytes(8));
        $original = $this->app->environment();

        try {
            $this->app->instance('env', 'testing');
            config(['backup.encryption_enabled' => false]);
            $this->artisan('backup:database', ['--destination' => $dir])->assertExitCode(0);
            $this->assertCount(1, glob($dir.'/*.sql'));
            $this->artisan('backup:database', ['--destination' => $dir, '--verify-only' => true])->assertExitCode(0);

            $this->app->instance('env', 'production');
            $this->artisan('backup:database', ['--destination' => $dir, '--verify-only' => true])->assertExitCode(1);
            $this->assertCount(1, glob($dir.'/*.sql'));
        } finally {
            $this->app->instance('env', $original);
            File::deleteDirectory($dir);
        }
    }
}
