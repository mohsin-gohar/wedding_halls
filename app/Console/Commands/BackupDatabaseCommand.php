<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Support\BackupSnapshotManifest;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use PDO;
use RuntimeException;
use Throwable;

class BackupDatabaseCommand extends Command
{
    protected $signature = 'backup:database
                            {--destination= : Custom destination directory for backup files}
                            {--retention-days=30 : Number of days to retain old backup files}
                            {--encrypt : Encrypt the database dump with AES-256-CBC (always required in production)}
                            {--key= : Secret key for encryption (defaults to BACKUP_ENCRYPTION_KEY env)}
                            {--verify-only : Only verify integrity of existing backup files}';

    protected $description = 'Create an automated database backup with checksum, encryption, and retention enforcement';

    public function handle(): int
    {
        // Verification is read-only. New backup artifacts are private from
        // their first write, regardless of the calling shell or scheduler.
        if ($this->option('verify-only')) {
            return $this->runBackup();
        }

        $previousMask = umask(0077);
        try {
            return $this->runBackup();
        } finally {
            umask($previousMask);
        }
    }

    private function runBackup(): int
    {
        $this->info('====================================================');
        $this->info('   Riwaj Grand — Automated Database Backup Engine   ');
        $this->info('====================================================');

        $destDir = $this->option('destination')
            ? (string) $this->option('destination')
            : storage_path('app/backups');

        if ($this->option('verify-only')) {
            if (! File::isDirectory($destDir)) {
                $this->error('No backup directory exists; no backup was verified.');

                return self::FAILURE;
            }

            return $this->verifyBackups($destDir);
        }

        if (! File::exists($destDir)) {
            File::makeDirectory($destDir, 0750, true, true);
        }

        // Protect directory against direct web download
        $htaccess = $destDir.'/.htaccess';
        if (! File::exists($htaccess)) {
            File::put($htaccess, "Deny from all\nOptions -Indexes\n");
        }
        $indexFile = $destDir.'/index.html';
        if (! File::exists($indexFile)) {
            File::put($indexFile, '<!DOCTYPE html><html><head><title>403 Forbidden</title></head><body><h1>403 Forbidden</h1></body></html>');
        }

        $connection = Config::get('database.default', 'mysql');
        $dbConfig = Config::get("database.connections.{$connection}", []);
        $dbName = (string) ($dbConfig['database'] ?? 'riwaj_grand');
        $safeDbName = preg_replace('/[^A-Za-z0-9._-]+/', '_', $dbName) ?: 'database';
        $timestamp = date('Y-m-d_H-i-s').'_'.bin2hex(random_bytes(4));
        $rawDumpFile = $destDir."/backup_{$safeDbName}_{$timestamp}.sql";

        $this->line("Target Database Engine : <info>{$connection}</info>");
        $this->line("Database Name          : <info>{$dbName}</info>");
        $this->line("Backup Destination     : <info>{$destDir}</info>");

        $shouldEncrypt = app()->environment('production') || $this->option('encrypt') || config('backup.encryption_enabled', false);
        $stream = null;
        $finalFile = $shouldEncrypt ? $rawDumpFile.'.enc' : $rawDumpFile;
        $stagingFile = $shouldEncrypt ? $finalFile.'.part' : $rawDumpFile;
        $published = false;
        try {
            // Encryption already requires an in-memory payload. Keep the
            // plaintext in memory from the beginning, never in an on-disk
            // SQL file that a terminated process could leave behind.
            if ($shouldEncrypt) {
                $stream = fopen('php://memory', 'w+b');
                if ($stream === false) {
                    throw new RuntimeException('Could not open in-memory backup stream.');
                }
            }
            $target = $stream ?? $rawDumpFile;
            $dumpSuccess = false;
            $exportedRowCounts = null;

            if ($connection === 'sqlite') {
                $dbPath = (string) ($dbConfig['database'] ?? database_path('database.sqlite'));

                if ($dbPath !== ':memory:' && File::exists($dbPath)) {
                    // A file-backed SQLite database is backed up as an exact
                    // copy of the database file.
                    if ($shouldEncrypt) {
                        $this->writeExact($target, File::get($dbPath));
                        $dumpSuccess = true;
                    } else {
                        $dumpSuccess = File::copy($dbPath, $rawDumpFile);
                    }
                } else {
                    // In-memory (or not yet created) SQLite: export schema and
                    // rows as SQL. Writing a header-only placeholder here used
                    // to be reported as a successful backup.
                    $dumpSuccess = $this->generateSqlFallback($target, $dbName, $exportedRowCounts);
                }
            } else {
                // One in-process, repeatable-read snapshot keeps data and
                // manifest in sync and never exposes a password to shell argv.
                // It also works when shared hosting disables exec().
                $dumpSuccess = $this->generateSqlFallback($target, $dbName, $exportedRowCounts);
            }

            $dumpSize = $shouldEncrypt ? ftell($stream) : (File::exists($rawDumpFile) ? File::size($rawDumpFile) : 0);
            if (! $dumpSuccess || ! $dumpSize) {
                throw new RuntimeException('Database dump generation failed.');
            }

            // Snapshot per-table row counts at the moment the dump is taken.
            // The DR drill must compare the restored copy against what was
            // actually dumped, not against a live database that keeps moving
            // (audit, cache and session rows change between dump and drill).
            $snapshotRowCounts = $exportedRowCounts ?? $this->captureRowCounts($connection);

            // Handle Authenticated Encryption (Encrypt-then-MAC AES-256-CBC + HMAC-SHA256)
            if ($shouldEncrypt) {
                $encKey = (string) ($this->option('key') ?: (config('backup.encryption_key') ?? config('app.key')));
                if ($encKey === '') {
                    throw new RuntimeException('Backup encryption key is unavailable.');
                }
                rewind($stream);
                $contents = stream_get_contents($stream);
                if ($contents === false || strlen($contents) !== $dumpSize) {
                    throw new RuntimeException('Could not read the complete backup payload.');
                }
                fclose($stream);
                $stream = null;
                $iv = random_bytes(16);
                $cipherKey = hash_hkdf('sha256', $encKey, 32, 'riwaj_backup_cipher');
                $macKey = hash_hkdf('sha256', $encKey, 32, 'riwaj_backup_mac');

                $cipherText = openssl_encrypt($contents, 'AES-256-CBC', $cipherKey, OPENSSL_RAW_DATA, $iv);
                if ($cipherText === false) {
                    throw new RuntimeException('Backup encryption failed.');
                }
                $mac = hash_hmac('sha256', $iv.$cipherText, $macKey, true);

                // Authenticated Payload: MAGIC (7) + IV (16) + MAC (32) + CIPHERTEXT
                $authPayload = 'ENC:v2:'.$iv.$mac.$cipherText;

                $this->writeExact($stagingFile, $authPayload);
                $this->line('<info>✅</info> Backup payload encrypted with Authenticated AES-256-CBC + HMAC-SHA256');
            }

            $this->ensurePrivateBackupFile($stagingFile);

            // Generate SHA256 Checksum
            $checksum = hash_file('sha256', $stagingFile);
            if ($checksum === false) {
                throw new RuntimeException('Could not checksum backup payload.');
            }
            $checksumFile = $finalFile.'.sha256';
            $this->writeExact($checksumFile, $checksum.'  '.basename($finalFile)."\n");

            // Row-count manifest: the restore drill validates against this.
            $this->writeRowCountManifest($finalFile, $connection, $snapshotRowCounts);
            $this->ensurePrivateBackupFile($checksumFile);
            $this->ensurePrivateBackupFile($finalFile.'.rows.json');
            // Publish only after both integrity sidecars exist. A process
            // interruption before rename leaves no discoverable archive.
            if ($shouldEncrypt && ! File::move($stagingFile, $finalFile)) {
                throw new RuntimeException('Could not publish encrypted backup.');
            }
            $this->ensurePrivateBackupFile($finalFile);
            $published = true;

            $fileSize = number_format(File::size($finalFile) / 1024, 2);
            $this->info('<info>✅</info> Backup created successfully: '.basename($finalFile)." ({$fileSize} KB)");
            $this->line("SHA256 Checksum : {$checksum}");

            // Retention Pruning
            $retentionDays = max(1, (int) $this->option('retention-days'));
            $this->pruneOldBackups($destDir, $retentionDays);

            // Audit & Log
            try {
                AuditLog::log(
                    'SYSTEM_DATABASE_BACKUP_CREATED',
                    'Database backup created: '.basename($finalFile)." ({$fileSize} KB). Checksum: {$checksum}",
                    null,
                    self::class,
                    basename($finalFile)
                );
            } catch (Throwable) {
                // Ignore audit logging error when DB is unavailable during offline backup
            }
            Log::info('Riwaj Grand database backup succeeded: '.basename($finalFile));

            return self::SUCCESS;
        } catch (Throwable $e) {
            if (! $published) {
                File::delete([$stagingFile, $finalFile, $finalFile.'.sha256', $finalFile.'.rows.json']);
            }
            $this->error('Database backup failed: '.$e->getMessage());
            Log::error('Riwaj Grand database backup failed: '.$e->getMessage(), ['exception' => $e]);

            try {
                AuditLog::log(
                    'SYSTEM_DATABASE_BACKUP_FAILED',
                    'Database backup failed: '.$e->getMessage(),
                    null,
                    self::class,
                    'FAILURE'
                );
            } catch (Throwable) {
                // Ignore audit logging error on backup failure
            }

            return self::FAILURE;
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    /**
     * Built-in SQL exporter used when the mysqldump CLI binary is not in PATH.
     *
     * This used to write a three-line header comment and report success, so a
     * host without mysqldump produced "backups" containing no schema and no
     * data at all. It now dumps every table (schema + rows) through PDO and
     * throws on any read/write failure so the command reports FAILURE instead
     * of a silent empty backup.
     */
    protected function generateSqlFallback(mixed $targetFile, string $dbName, ?array &$exportedRowCounts = null): bool
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();
        $pdo = $connection->getPdo();

        // Keep all InnoDB table reads on one repeatable-read snapshot.
        // Do not change or close a transaction already owned by the caller.
        $ownsSnapshot = $driver === 'mysql' && ! $pdo->inTransaction();
        if ($ownsSnapshot) {
            $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $pdo->beginTransaction();
        }

        try {
            // Always dump the schema the connection is actually attached to.
            // Trusting a caller-supplied name meant a mismatched name produced a
            // header-only file that was still reported as a successful backup.
            $schemaName = $dbName;

            if ($driver === 'mysql') {
                $connected = $pdo->query('SELECT DATABASE()')->fetchColumn();

                if (is_string($connected) && $connected !== '') {
                    $schemaName = $connected;
                }
            }

            $header = "-- Riwaj Grand Database Backup (built-in PHP exporter) --\n"
                .'-- Date: '.date('Y-m-d H:i:s')."\n"
                ."-- Database: {$schemaName}\n"
                ."-- Driver: {$driver}\n\n";

            if ($driver === 'mysql') {
                $header .= "SET FOREIGN_KEY_CHECKS=0;\n\n";
            }

            $this->writeExact($targetFile, $header);

            $tables = $this->listBackupTables($pdo, $driver, $schemaName);

            $rowCounts = [];
            foreach ($tables as $table) {
                $createSql = $this->createTableSql($pdo, $driver, $table);

                $this->appendExact($targetFile, 'DROP TABLE IF EXISTS '.$this->quoteIdentifier($driver, $table).";\n{$createSql};\n\n");
                $rowCounts[$table] = $this->appendTableRows($targetFile, $pdo, $driver, $table);
            }

            if ($driver === 'mysql') {
                $this->appendExact($targetFile, "SET FOREIGN_KEY_CHECKS=1;\n");
            }

            if ($tables === []) {
                // A dump with no tables is not a backup. Reporting success here is
                // exactly the silent-empty-backup defect this exporter replaced.
                throw new RuntimeException(
                    "Database backup produced no tables for schema '{$schemaName}'; refusing to report a header-only file as a backup."
                );
            }

            $exportedRowCounts = $rowCounts;

            return true;
        } finally {
            if ($ownsSnapshot && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }
    }

    /**
     * Per-table row counts captured at the moment the dump is written.
     *
     * @return array<string, int>
     */
    protected function captureRowCounts(string $connection): array
    {
        $conn = DB::connection($connection);
        $pdo = $conn->getPdo();
        $driver = $conn->getDriverName();

        if ($driver === 'mysql') {
            $tables = $pdo->query(
                "SELECT TABLE_NAME FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'
                 ORDER BY TABLE_NAME"
            )->fetchAll(PDO::FETCH_COLUMN);
        } elseif ($driver === 'sqlite') {
            $tables = $pdo->query(
                "SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name"
            )->fetchAll(PDO::FETCH_COLUMN);
        } else {
            $tables = [];
        }

        $counts = [];

        foreach ($tables as $table) {
            $statement = $pdo->query('SELECT COUNT(*) FROM '.$this->quoteIdentifier($driver, $table));

            if ($statement !== false) {
                $counts[$table] = (int) $statement->fetchColumn();
            }
        }

        return $counts;
    }

    /**
     * Persist the snapshot row counts next to the backup so the disaster
     * recovery drill has a stable baseline.
     *
     * @param  array<string, int>  $rowCounts
     */
    protected function writeRowCountManifest(string $finalFile, string $connection, array $rowCounts): void
    {
        if ($rowCounts === []) {
            throw new RuntimeException('Backup has no snapshot row counts.');
        }
        $manifest = [
            'format' => 'riwaj-grand-row-counts-v1',
            'connection' => $connection,
            'generated_at' => date('c'),
            'table_count' => count($rowCounts),
            'total_rows' => array_sum($rowCounts),
            'tables' => $rowCounts,
        ];
        $this->writeExact($finalFile.'.rows.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    private function ensurePrivateBackupFile(string $path): void
    {
        if (is_link($path) || ! is_file($path)) {
            throw new RuntimeException('Backup artifact is not a regular file.');
        }

        // Windows local development cannot provide POSIX permission bits.
        // Hostinger and the production Linux runtime enforce owner-only access.
        if (PHP_OS_FAMILY === 'Windows') {
            return;
        }

        if (! chmod($path, 0600)) {
            throw new RuntimeException('Could not secure backup artifact permissions.');
        }

        clearstatcache(true, $path);
        $mode = fileperms($path);
        if ($mode === false || ($mode & 0777) !== 0600) {
            throw new RuntimeException('Backup artifact permissions are not owner-only.');
        }
    }

    protected function writeExact(mixed $path, string $contents): void
    {
        $written = is_resource($path) ? fwrite($path, $contents) : File::put($path, $contents);
        if ($written !== strlen($contents)) {
            throw new RuntimeException('Backup file write was incomplete.');
        }
    }

    protected function appendExact(mixed $path, string $contents): void
    {
        $written = is_resource($path) ? fwrite($path, $contents) : File::append($path, $contents);
        if ($written !== strlen($contents)) {
            throw new RuntimeException('Backup file append was incomplete.');
        }
    }

    /** @return array<int, string> */
    protected function listBackupTables(PDO $pdo, string $driver, string $dbName): array
    {
        if ($driver === 'mysql') {
            $stmt = $pdo->prepare(
                "SELECT TABLE_NAME FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE'
                 ORDER BY TABLE_NAME"
            );
            $stmt->execute([$dbName]);

            return $stmt->fetchAll(PDO::FETCH_COLUMN);
        }

        if ($driver === 'sqlite') {
            return $pdo
                ->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")
                ->fetchAll(PDO::FETCH_COLUMN);
        }

        throw new RuntimeException("Unsupported database driver '{$driver}' for the built-in SQL backup exporter.");
    }

    protected function createTableSql(PDO $pdo, string $driver, string $table): string
    {
        if ($driver === 'mysql') {
            $row = $pdo->query('SHOW CREATE TABLE '.$this->quoteIdentifier('mysql', $table))->fetch(PDO::FETCH_ASSOC);
            $sql = is_array($row) ? ($row['Create Table'] ?? null) : null;
        } else {
            $sql = $pdo->query('SELECT sql FROM sqlite_master WHERE type = '.$pdo->quote('table').' AND name = '.$pdo->quote($table))->fetchColumn();
        }

        if (! is_string($sql) || $sql === '') {
            throw new RuntimeException("Could not read the schema for table '{$table}'.");
        }

        return $sql;
    }

    protected function quoteIdentifier(string $driver, string $identifier): string
    {
        return $driver === 'mysql' ? "`{$identifier}`" : '"'.$identifier.'"';
    }

    protected function appendTableRows(mixed $targetFile, PDO $pdo, string $driver, string $table): int
    {
        $statement = $pdo->query('SELECT * FROM '.$this->quoteIdentifier($driver, $table));

        if ($statement === false) {
            throw new RuntimeException("Could not read rows from table '{$table}'.");
        }

        $insertHeader = null;
        $batch = [];
        $rowCount = 0;

        while (($row = $statement->fetch(PDO::FETCH_ASSOC)) !== false) {
            $rowCount++;
            if ($insertHeader === null) {
                $columns = array_map(
                    fn ($column) => $this->quoteIdentifier($driver, $column),
                    array_keys($row)
                );

                $insertHeader = 'INSERT INTO '.$this->quoteIdentifier($driver, $table)
                    .' ('.implode(', ', $columns).") VALUES\n";
            }

            $batch[] = '  ('.implode(', ', array_map(
                fn ($value) => $this->sqlLiteral($pdo, $value),
                array_values($row)
            )).')';

            if (count($batch) >= 200) {
                $this->appendExact($targetFile, $insertHeader.implode(",\n", $batch).";\n");
                $batch = [];
            }
        }

        if ($batch !== [] && $insertHeader !== null) {
            $this->appendExact($targetFile, $insertHeader.implode(",\n", $batch).";\n");
        }

        if ($insertHeader !== null) {
            $this->appendExact($targetFile, "\n");
        }

        return $rowCount;
    }

    protected function sqlLiteral(PDO $pdo, mixed $value): string
    {
        if ($value === null) {
            return 'NULL';
        }

        if (is_int($value)) {
            return (string) $value;
        }

        if (is_float($value)) {
            return is_finite($value) ? var_export($value, true) : 'NULL';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        $value = (string) $value;

        // Binary payloads (BLOB columns) must stay byte-exact.
        if (preg_match('//u', $value) !== 1) {
            return "X'".bin2hex($value)."'";
        }

        $quoted = $pdo->quote($value);

        if ($quoted === false) {
            throw new RuntimeException('Failed to quote a value while exporting a table.');
        }

        return $quoted;
    }

    protected function pruneOldBackups(string $dir, int $days): void
    {
        $cutoff = time() - ($days * 86400);
        $files = File::files($dir);
        $prunedCount = 0;

        foreach ($files as $file) {
            $path = $file->getPathname();
            $filename = $file->getFilename();

            if ($file->isLink() || ! preg_match('/^backup_[A-Za-z0-9._-]+_\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}_[a-f0-9]{8}\.sql(?:\.enc)?(?:\.part|\.sha256|\.rows\.json)?$/D', $filename)) {
                continue;
            }

            if ($file->getMTime() < $cutoff) {
                File::delete($path);
                $prunedCount++;
            }
        }

        if ($prunedCount > 0) {
            $this->line("<info>ℹ️</info> Pruned {$prunedCount} old backup files older than {$days} days.");
        }
    }

    protected function verifyBackups(string $dir): int
    {
        $this->info("Verifying existing backups in: {$dir}");
        $files = File::files($dir);
        $verified = 0;
        $failed = 0;

        foreach ($files as $file) {
            $path = $file->getPathname();
            if (! str_ends_with($path, '.sql') && ! str_ends_with($path, '.sql.enc')) {
                continue;
            }

            if (app()->environment('production') && ! str_ends_with($path, '.sql.enc')) {
                $this->error('Unencrypted production backup detected: '.basename($path));
                $failed++;

                continue;
            }

            if ($file->getSize() === 0) {
                $this->error('Empty backup archive: '.basename($path));
                $failed++;

                continue;
            }

            $checksumFile = $path.'.sha256';
            if (! File::exists($checksumFile)) {
                $this->warn('Missing checksum for: '.basename($path));
                $failed++;

                continue;
            }

            if (BackupSnapshotManifest::read($path.'.rows.json') === null) {
                $this->error('Missing or invalid row-count manifest for: '.basename($path));
                $failed++;

                continue;
            }

            $expectedChecksum = trim(explode(' ', File::get($checksumFile))[0] ?? '');
            $actualChecksum = hash_file('sha256', $path);

            if (hash_equals($expectedChecksum, $actualChecksum)) {
                $this->line('<info>PASS</info> '.basename($path).' [SHA256 OK]');
                $verified++;
            } else {
                $this->error('CORRUPT '.basename($path).' [SHA256 MISMATCH]');
                $failed++;
            }
        }

        $this->table(['Metric', 'Count'], [
            ['Verified Backups', $verified],
            ['Failed / Corrupt', $failed],
        ]);

        if ($verified === 0) {
            $this->error('No backup archive passed verification.');
        }

        return $failed === 0 && $verified > 0 ? self::SUCCESS : self::FAILURE;
    }
}
