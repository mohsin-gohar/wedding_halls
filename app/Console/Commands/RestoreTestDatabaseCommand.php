<?php

namespace App\Console\Commands;

use App\Support\BackupSnapshotManifest;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

class RestoreTestDatabaseCommand extends Command
{
    protected $signature = 'backup:restore-test
                            {--file= : Specific backup file path to test restore}
                            {--target-db= : Pre-provisioned isolated test database name}
                            {--key= : Decryption key if payload is encrypted}
                            {--force-dr-test-db : Confirm restoration into isolated test DB}';

    protected $description = 'Restore and verify a backup only in a dedicated, empty MySQL or MariaDB drill database';

    public function handle(): int
    {
        // Reject unsafe target names before opening any backup or connection.
        $targetDb = (string) ($this->option('target-db') ?: config('disaster-recovery.database') ?: 'riwaj_grand_dr_test');
        $source = (array) config('database.connections.mysql', []);
        if (! preg_match('/^[A-Za-z0-9_]{1,64}$/D', $targetDb)
            || ! preg_match('/(?:^|_)dr_test(?:_[A-Za-z0-9]+)?$/D', $targetDb)
            || strcasecmp($targetDb, (string) ($source['database'] ?? '')) === 0) {
            return $this->failDrill('Target must be a distinct, explicitly designated DR test database.');
        }

        $backupFile = $this->option('file') ?: $this->latestArchive(storage_path('app/backups'));
        if (! is_string($backupFile) || ! File::isFile($backupFile) || ! $this->isArchive($backupFile)) {
            return $this->failDrill('No backup archive available for disaster recovery drill.');
        }

        // A successful drill must have both integrity evidence and a snapshot
        // baseline, not an arbitrary SQL file or current live row counts.
        $checksumFile = $backupFile.'.sha256';
        $manifestFile = $backupFile.'.rows.json';
        if (! File::isFile($checksumFile) || ! File::isFile($manifestFile)) {
            return $this->failDrill('Checksum and row-count manifest are required.');
        }
        $expectedChecksum = preg_split('/\s+/', trim(File::get($checksumFile)))[0] ?? '';
        if (! preg_match('/^[a-f0-9]{64}$/Di', $expectedChecksum)
            || ! hash_equals(strtolower($expectedChecksum), hash_file('sha256', $backupFile))) {
            return $this->failDrill('Backup checksum mismatch.');
        }

        $expectedRows = BackupSnapshotManifest::read($manifestFile);
        if ($expectedRows === null) {
            return $this->failDrill('The row-count manifest is missing, invalid or inconsistent.');
        }

        if (DB::connection()->getDriverName() !== 'mysql') {
            return $this->failDrill('Restoring into an isolated database requires a MySQL connection.');
        }
        if (strcasecmp($targetDb, (string) DB::connection()->getDatabaseName()) === 0) {
            return $this->failDrill('The drill target matches the effective source database.');
        }
        if (! $this->option('force-dr-test-db')) {
            return $this->failDrill('Pass --force-dr-test-db to confirm the isolated target.');
        }

        $target = (array) config('disaster-recovery', []);
        if (($target['database'] ?? null) !== $targetDb
            || empty($target['host']) || empty($target['username']) || empty($target['password'])
            || strcasecmp((string) $target['username'], (string) ($source['username'] ?? '')) === 0) {
            return $this->failDrill('Configure a dedicated DR host, database and restricted account; source credentials cannot be reused.');
        }

        try {
            // Decrypt in memory; a failed drill must never leave an extra
            // plaintext backup file on disk. New encrypted dumps use ENC:v2.
            $payload = File::get($backupFile);
            if (str_ends_with($backupFile, '.enc')) {
                $payload = $this->decrypt($payload);
            }
            if ($payload === '' || ! preg_match('/\bCREATE\s+TABLE\b/i', $payload)) {
                return $this->failDrill('Backup does not contain a SQL schema payload.');
            }

            $host = (string) $target['host'];
            $port = (int) ($target['port'] ?? 3306);
            if (! preg_match('/^[A-Za-z0-9.:-]+$/D', $host) || $port < 1 || $port > 65535) {
                return $this->failDrill('Invalid dedicated DR connection settings.');
            }
            $targetPdo = new PDO(
                "mysql:host={$host};port={$port};dbname={$targetDb};charset=utf8mb4",
                (string) $target['username'],
                (string) $target['password'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::MYSQL_ATTR_MULTI_STATEMENTS => true]
            );
            if (! $this->hasOnlyTargetGrants($targetPdo, $targetDb)) {
                return $this->failDrill('DR account privileges must be restricted to the exact target database.');
            }
            if (! $this->isEmptyTarget($targetPdo)) {
                return $this->failDrill('The DR database is not empty. Provision a new isolated target; no tables were overwritten.');
            }

            $import = $targetPdo->query($payload);
            while ($import->nextRowset()) {
                // Drain every statement so a later import failure is observed.
            }
            $import->closeCursor();
            $targetTables = $targetPdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
            $missing = array_values(array_diff(array_keys($expectedRows), $targetTables));
            $extra = array_values(array_diff($targetTables, array_keys($expectedRows)));
            $mismatches = [];
            foreach ($expectedRows as $table => $expectedCount) {
                if (in_array($table, $targetTables, true)) {
                    $actual = (int) $targetPdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
                    if ($actual !== $expectedCount) {
                        $mismatches[] = [$table, $expectedCount, $actual];
                    }
                }
            }
            $compared = count($expectedRows) - count($missing);
        } catch (Throwable $exception) {
            // Do not expose connection credentials or SQL contents in output.
            return $this->failDrill('Restore or validation failed ('.get_class($exception).'). The isolated target may contain partial data; provision a fresh target before retrying.');
        }

        $differences = count($missing) + count($extra) + count($mismatches);
        $this->table(['Status', 'Checksum', 'Tables compared', 'Differences'], [[
            $differences === 0 ? 'RESTORE VERIFIED' : 'RESTORE MISMATCH', 'VERIFIED', $compared, $differences,
        ]]);
        if ($differences !== 0) {
            return $this->failDrill('The restored copy does not match the backup snapshot.');
        }
        $this->info('Disaster Recovery Drill Completed Successfully!');

        return self::SUCCESS;
    }

    protected function latestArchive(string $directory): ?string
    {
        if (! File::isDirectory($directory)) {
            return null;
        }
        $archives = array_values(array_filter(File::files($directory), fn ($file) => $this->isArchive($file->getFilename())));
        usort($archives, fn ($a, $b) => $b->getMTime() <=> $a->getMTime() ?: strcmp($b->getFilename(), $a->getFilename()));

        return $archives === [] ? null : $archives[0]->getPathname();
    }

    protected function isArchive(string $path): bool
    {
        return preg_match('/^backup_[A-Za-z0-9._-]+\.sql(?:\.enc)?$/D', basename($path)) === 1;
    }

    protected function decrypt(string $payload): string
    {
        $key = (string) ($this->option('key') ?: (config('backup.encryption_key') ?? config('app.key')));
        if ($key === '' || ! str_starts_with($payload, 'ENC:v2:') || strlen($payload) < 71) {
            throw new RuntimeException('Invalid authenticated backup format or missing key.');
        }
        $iv = substr($payload, 7, 16);
        $mac = substr($payload, 23, 32);
        $ciphertext = substr($payload, 55);
        $expectedMac = hash_hmac('sha256', $iv.$ciphertext, hash_hkdf('sha256', $key, 32, 'riwaj_backup_mac'), true);
        if (! hash_equals($expectedMac, $mac)) {
            throw new RuntimeException('Backup MAC mismatch.');
        }
        $decrypted = openssl_decrypt($ciphertext, 'AES-256-CBC', hash_hkdf('sha256', $key, 32, 'riwaj_backup_cipher'), OPENSSL_RAW_DATA, $iv);
        if ($decrypted === false) {
            throw new RuntimeException('Backup decryption failed.');
        }

        return $decrypted;
    }

    protected function hasOnlyTargetGrants(PDO $pdo, string $targetDb): bool
    {
        // MySQL 8 and MariaDB 12.3 have different grant semantics. Do
        // not infer literal wildcard handling from a missing variable.
        $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
        if (preg_match('/^(?:5\.5\.5-)?12\.3\.[0-9]+-MariaDB(?:[-+.]|$)/i', $version)) {
            $literalGrants = false;
            // PUBLIC privileges are inherited even when no user role is
            // active. If the server will not reveal them, refuse the drill.
            try {
                $public = $pdo->query('SHOW GRANTS FOR PUBLIC')->fetchAll(PDO::FETCH_COLUMN);
            } catch (PDOException $exception) {
                // MariaDB returns 1141 when the implicit PUBLIC principal
                // does not have any grant defined. Permission errors (and
                // any other unexpected error) must never permit import.
                if ((int) ($exception->errorInfo[1] ?? 0) !== 1141) {
                    return false;
                }
                $public = [];
            }
            if (! $this->publicGrantsAreEmpty($public)) {
                return false;
            }
        } elseif (preg_match('/^8\.[0-9]+\.[0-9]+(?:[-+.]|$)/D', $version) && stripos($version, 'MariaDB') === false) {
            $setting = strtoupper((string) $pdo->query('SELECT @@GLOBAL.partial_revokes')->fetchColumn());
            if (! in_array($setting, ['0', '1', 'OFF', 'ON'], true)
                || (string) $pdo->query('SELECT @@GLOBAL.mandatory_roles')->fetchColumn() !== '') {
                return false;
            }
            $literalGrants = in_array($setting, ['1', 'ON'], true);
        } else {
            return false;
        }

        return $this->grantsAreScoped($pdo->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_COLUMN), $targetDb, $literalGrants);
    }

    protected function publicGrantsAreEmpty(array $grants): bool
    {
        foreach ($grants as $grant) {
            if (! preg_match('/^GRANT USAGE ON \*\.\* TO [`\x27]?PUBLIC[`\x27]?$/Di', $grant)) {
                return false;
            }
        }

        return true;
    }

    protected function grantsAreScoped(array $grants, string $targetDb, bool $literalGrants): bool
    {
        $grantName = $literalGrants ? $targetDb : str_replace('_', '\\_', $targetDb);
        $scoped = false;
        foreach ($grants as $grant) {
            if (stripos($grant, 'WITH GRANT OPTION') !== false) {
                return false;
            }
            if (preg_match('/^GRANT USAGE ON \*\.\* TO /i', $grant)) {
                continue;
            }
            if (! preg_match('/^GRANT [A-Z_, ]+ ON `?'.preg_quote($grantName, '/').'`?\.\* TO /i', $grant)) {
                return false;
            }
            $scoped = true;
        }

        return $scoped;
    }

    protected function isEmptyTarget(PDO $pdo): bool
    {
        foreach (['TABLES' => 'TABLE_SCHEMA', 'ROUTINES' => 'ROUTINE_SCHEMA', 'EVENTS' => 'EVENT_SCHEMA'] as $table => $column) {
            if ((int) $pdo->query("SELECT COUNT(*) FROM information_schema.{$table} WHERE {$column} = DATABASE()")->fetchColumn() > 0) {
                return false;
            }
        }

        return true;
    }

    protected function failDrill(string $message): int
    {
        $this->error('DR DRILL FAILED: '.$message);

        return self::FAILURE;
    }
}
