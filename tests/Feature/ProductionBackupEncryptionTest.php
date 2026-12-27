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
