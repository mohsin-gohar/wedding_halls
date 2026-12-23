<?php

namespace Tests\Feature;

use App\Console\Commands\BackupDatabaseCommand;
use App\Support\DatabaseBackupSet;
use Illuminate\Console\OutputStyle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use ReflectionMethod;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

class BackupSetSafetyTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = storage_path('framework/testing/backup-set-'.bin2hex(random_bytes(6)));
        File::makeDirectory($this->root, 0700, true);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public function test_empty_or_unrelated_checksum_only_directory_cannot_verify(): void
    {
        $this->assertSame(1, $this->verify());
        File::put($this->root.'/unrelated.sql', '-- unrelated');
        File::put($this->root.'/unrelated.sql.sha256', hash_file('sha256', $this->root.'/unrelated.sql'));
        $this->assertSame(1, $this->verify());
        $this->assertStringContainsString('No complete backup sets verified', Artisan::output());
    }

    public function test_missing_invalid_and_valid_manifest_are_distinguished(): void
    {
        $payload = $this->root.'/backup_fixture_2026-12-23_00-00-00.sql';
        File::put($payload, '-- synthetic backup');
        File::put($payload.'.sha256', hash_file('sha256', $payload));
        $this->assertSame(1, $this->verify());
        $this->assertStringContainsString('INCOMPLETE', Artisan::output());
        File::put($payload.'.rows.json', '{bad json');
        $this->assertSame(1, $this->verify());
        $this->writeManifest($payload, 99);
        $this->assertSame(1, $this->verify());
        $this->writeManifest($payload, 1);
        $this->assertSame(0, $this->verify());
        $this->assertStringContainsString('restore not performed', Artisan::output());
        File::put($payload, '-- changed payload');
        $this->assertSame(1, $this->verify());
        $this->assertStringContainsString('CORRUPT', Artisan::output());
    }

    public function test_retention_only_removes_recognized_old_sets_as_a_unit(): void
    {
        $fresh = $this->root.'/backup_fixture_2026-12-23_00-00-00_aabbccdd.sql.enc';
        $old = $this->root.'/backup_fixture_2026-11-01_00-00-00.sql';
        foreach ([$fresh, $old] as $p) {
            File::put($p, 'fixture');
            File::put($p.'.sha256', hash_file('sha256', $p));
            $this->writeManifest($p, 1);
        }
        $unrelated = $this->root.'/keep-me.sql';
        File::put($unrelated, 'unrelated');
        File::put($unrelated.'.sha256', hash_file('sha256', $unrelated));
        touch($unrelated, time() - 31 * 86400);
        touch($unrelated.'.sha256', time() - 31 * 86400);
        // Different companion ages must not break a fresh set or save an old one.
        touch($fresh.'.sha256', time() - 31 * 86400);
        touch($fresh.'.rows.json', time() - 31 * 86400);
        touch($old, time() - 31 * 86400);
        $command = new BackupDatabaseCommand;
        $command->setLaravel($this->app);
        $command->setOutput(new OutputStyle(new ArrayInput([]), new BufferedOutput));
        (new ReflectionMethod($command, 'pruneOldBackups'))->invoke($command, $this->root, 30);
        foreach ([$fresh, $fresh.'.sha256', $fresh.'.rows.json', $unrelated, $unrelated.'.sha256'] as $p) {
            $this->assertFileExists($p);
        }
        foreach ([$old, $old.'.sha256', $old.'.rows.json'] as $p) {
            $this->assertFileDoesNotExist($p);
        }
    }

    public function test_configured_encryption_is_used_and_can_be_unlocked_with_explicit_key(): void
    {
        config(['backup.encryption_enabled' => true, 'backup.encryption_key' => 'dedicated-fixture-key']);
        $this->assertSame('dedicated-fixture-key', DatabaseBackupSet::encryptionKey());
        $this->assertSame('previous-app-key', DatabaseBackupSet::encryptionKey('previous-app-key'));
        $this->assertSame(0, Artisan::call('backup:database', ['--destination' => $this->root]));
        $payloads = array_values(array_filter(File::files($this->root), fn ($f) => str_ends_with($f->getFilename(), '.sql.enc')));
        $this->assertCount(1, $payloads);
        $payload = File::get($payloads[0]->getPathname());
        $this->assertStringStartsWith('ENC:v2:', $payload);
        $iv = substr($payload, 7, 16);
        $mac = substr($payload, 23, 32);
        $cipher = substr($payload, 55);
        $this->assertSame($mac, hash_hmac('sha256', $iv.$cipher, hash_hkdf('sha256', 'dedicated-fixture-key', 32, 'riwaj_backup_mac'), true));
        $this->assertSame(0, $this->verify());
        if (config('database.default') === 'sqlite') {
            $this->assertSame(1, Artisan::call('backup:restore-test', ['--file' => $payloads[0]->getPathname()]));
            $output = Artisan::output();
            $this->assertStringContainsString('authenticated & decrypted successfully', $output);
            $this->assertStringContainsString('requires a MySQL connection', $output);
        }
    }

    public function test_empty_configured_key_refuses_encrypted_backup_without_partial_files(): void
    {
        config(['backup.encryption_enabled' => true, 'backup.encryption_key' => '']);
        $this->assertSame(1, Artisan::call('backup:database', ['--destination' => $this->root]));
        $this->assertStringContainsString('No backup encryption key configured', Artisan::output());
        $this->assertSame([], array_values(array_filter(File::files($this->root), fn ($f) => str_starts_with($f->getFilename(), 'backup_'))));
    }

    private function verify(): int
    {
        return Artisan::call('backup:database', ['--destination' => $this->root, '--verify-only' => true]);
    }

    private function writeManifest(string $payload, int $total): void
    {
        File::put($payload.'.rows.json', json_encode([
            'format' => 'riwaj-grand-row-counts-v1',
            'connection' => 'mysql',
            'table_count' => 1,
            'total_rows' => $total,
            'tables' => ['bookings' => 1],
        ], JSON_THROW_ON_ERROR));
    }
}
