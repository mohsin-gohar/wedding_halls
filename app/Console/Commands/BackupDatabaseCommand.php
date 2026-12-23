<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Support\DatabaseBackupSet;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use PDO;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Throwable;

class BackupDatabaseCommand extends Command
{
    protected $signature = 'backup:database
                            {--destination= : Custom destination directory for backup files}
                            {--retention-days=30 : Number of days to retain old backup files}
                            {--encrypt : Encrypt the database dump with AES-256-CBC}
                            {--key= : Secret key for encryption (defaults to BACKUP_ENCRYPTION_KEY env)}
                            {--verify-only : Only verify integrity of existing backup files}';

    protected $description = 'Create an automated database backup with checksum, encryption, and retention enforcement';

    private array $dumpRowCounts = [];

    public function handle(): int
    {
        $this->info('====================================================');
        $this->info('   Riwaj Grand — Automated Database Backup Engine   ');
        $this->info('====================================================');

        $destDir = $this->option('destination')
            ? (string) $this->option('destination')
            : storage_path('app/backups');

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

        if ($this->option('verify-only')) {
            return $this->verifyBackups($destDir);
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

        try {
            $this->dumpRowCounts = [];
            if (! touch($rawDumpFile) || ! chmod($rawDumpFile, 0600)) {
                throw new RuntimeException('Could not create a private backup file.');
            }
            $pdo = DB::connection($connection)->getPdo();
            $dumpClient = (new ExecutableFinder)->find('mysqldump');
            if ($connection === 'sqlite' && $dbName !== ':memory:' && ! $pdo->inTransaction()) {
                // VACUUM INTO includes committed WAL contents and yields a
                // consistent file snapshot instead of copying a moving file.
                $pdo->exec('VACUUM INTO '.$pdo->quote($rawDumpFile));
                $snapshot = new PDO('sqlite:'.$rawDumpFile);
                foreach ($this->listBackupTables($snapshot, 'sqlite', $dbName) as $table) {
                    $this->dumpRowCounts[$table] = (int) $snapshot->query(
                        'SELECT COUNT(*) FROM '.$this->quoteIdentifier('sqlite', $table)
                    )->fetchColumn();
                }
                $snapshot = null;
                $dumpSuccess = true;
            } elseif ($connection === 'sqlite' || $pdo->inTransaction() || ! $dumpClient) {
                // A native child cannot see an outer test transaction's rows.
                // The in-process exporter counts precisely the rows it writes.
                $dumpSuccess = $this->generateSqlFallback($rawDumpFile, $dbName);
            } else {
                $dumpSuccess = $this->generateNativeDump($dumpClient, $rawDumpFile, $dbConfig, $dbName);
            }

            if (! $dumpSuccess || ! File::exists($rawDumpFile) || $this->dumpRowCounts === []) {
                throw new RuntimeException('Database dump generation failed.');
            }

            // The manifest describes exported rows, never a later live COUNT.
            $snapshotRowCounts = $this->dumpRowCounts;

            $finalFile = $rawDumpFile;

            // Handle Authenticated Encryption (Encrypt-then-MAC AES-256-CBC + HMAC-SHA256)
            $shouldEncrypt = $this->option('encrypt') || config('backup.encryption_enabled', false);
            if ($shouldEncrypt) {
                $encKey = DatabaseBackupSet::encryptionKey($this->option('key'));
                $encryptedFile = $rawDumpFile.'.enc';
                $contents = File::get($rawDumpFile);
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

                if (! touch($encryptedFile) || ! chmod($encryptedFile, 0600)) {
                    throw new RuntimeException('Could not create a private encrypted backup.');
                }
                $this->writeBackupBytes($encryptedFile, $authPayload);
                File::delete($rawDumpFile);
                $finalFile = $encryptedFile;
                $this->line('<info>✅</info> Backup payload encrypted with Authenticated AES-256-CBC + HMAC-SHA256');
            }

            // Generate SHA256 Checksum
            $checksum = hash_file('sha256', $finalFile);
            $checksumFile = $finalFile.'.sha256';
            $this->writeBackupBytes($checksumFile, $checksum.'  '.basename($finalFile)."\n");

            // Row-count manifest: the restore drill validates against this.
            $this->writeRowCountManifest($finalFile, $connection, $snapshotRowCounts);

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
            foreach ([$rawDumpFile, $rawDumpFile.'.enc', $rawDumpFile.'.sha256', $rawDumpFile.'.enc.sha256', $rawDumpFile.'.rows.json', $rawDumpFile.'.enc.rows.json'] as $partial) {
                File::delete($partial);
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
        }
    }

    private function generateNativeDump(string $client, string $target, array $config, string $database): bool
    {
        $process = new Process([
            $client,
            '--host='.(string) ($config['host'] ?? '127.0.0.1'),
            '--port='.(string) ($config['port'] ?? '3306'),
            '--user='.(string) ($config['username'] ?? 'root'),
            '--single-transaction', '--skip-lock-tables', '--skip-extended-insert',
            '--hex-blob', '--no-tablespaces', '--', $database,
        ], null, ['MYSQL_PWD' => (string) ($config['password'] ?? '')]);
        $process->setTimeout(120);
        $handle = fopen($target, 'wb');
        if ($handle === false) {
            throw new RuntimeException('Could not open native backup output.');
        }
        try {
            $process->run(function (string $type, string $buffer) use ($handle, $process): void {
                if ($type === Process::OUT && fwrite($handle, $buffer) !== strlen($buffer)) {
                    throw new RuntimeException('Could not write native backup output.');
                }
                $process->clearOutput();
                $process->clearErrorOutput();
            });
        } finally {
            if ($process->isRunning()) {
                $process->stop(1);
            }
            fclose($handle);
        }
        if (! $process->isSuccessful()) {
            throw new RuntimeException('Native database dump failed; check the approved MySQL client and connection.');
        }

        $this->dumpRowCounts = $this->countNativeDumpRows($target);

        return $this->dumpRowCounts !== [];
    }

    /** Count single-row INSERT statements emitted by --skip-extended-insert. */
    protected function countNativeDumpRows(string $file): array
    {
        $counts = [];
        $handle = fopen($file, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Could not read completed dump.');
        }
        try {
            while (($line = fgets($handle)) !== false) {
                if (preg_match('/^CREATE TABLE `([A-Za-z0-9_]+)` \(/', $line, $match)) {
                    $counts[$match[1]] = 0;
                } elseif (preg_match('/^INSERT INTO `([A-Za-z0-9_]+)` VALUES \(/', $line, $match)) {
                    if (! array_key_exists($match[1], $counts)) {
                        throw new RuntimeException('Native dump contains rows without a recognized table.');
                    }
                    $counts[$match[1]]++;
                } elseif (str_starts_with($line, 'INSERT INTO ')) {
                    throw new RuntimeException('Native dump uses an unsupported INSERT format.');
                }
            }
            if (! feof($handle)) {
                throw new RuntimeException('Could not read complete native dump.');
            }
        } finally {
            fclose($handle);
        }

        return $counts;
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
    protected function generateSqlFallback(string $targetFile, string $dbName): bool
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();
        $pdo = $connection->getPdo();
        if (! $pdo->inTransaction()) {
            if ($driver === 'mysql') {
                $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            }

            return $connection->transaction(fn () => $this->generateSqlFallback($targetFile, $dbName));
        }
        $this->dumpRowCounts = [];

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

        $this->writeBackupBytes($targetFile, $header);

        $tables = $this->listBackupTables($pdo, $driver, $schemaName);

        foreach ($tables as $table) {
            $createSql = $this->createTableSql($pdo, $driver, $table);

            $this->writeBackupBytes($targetFile, 'DROP TABLE IF EXISTS '.$this->quoteIdentifier($driver, $table).";\n{$createSql};\n\n", true);
            $this->dumpRowCounts[$table] = $this->appendTableRows($targetFile, $pdo, $driver, $table);
        }

        if ($driver === 'mysql') {
            $this->writeBackupBytes($targetFile, "SET FOREIGN_KEY_CHECKS=1;\n", true);
        }

        if ($tables === []) {
            // A dump with no tables is not a backup. Reporting success here is
            // exactly the silent-empty-backup defect this exporter replaced.
            throw new RuntimeException(
                "Database backup produced no tables for schema '{$schemaName}'; refusing to report a header-only file as a backup."
            );
        }

        return true;
    }

    /**
     * Persist the snapshot row counts next to the backup so the disaster
     * recovery drill has a stable baseline.
     *
     * @param  array<string, int>  $rowCounts
     */
    protected function writeRowCountManifest(string $finalFile, string $connection, array $rowCounts): void
    {
        $manifest = [
            'format' => 'riwaj-grand-row-counts-v1',
            'connection' => $connection,
            'generated_at' => date('c'),
            'table_count' => count($rowCounts),
            'total_rows' => array_sum($rowCounts),
            'tables' => $rowCounts,
        ];
        if (File::put($finalFile.'.rows.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)) === false) {
            throw new RuntimeException('Could not write backup row-count manifest.');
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

    protected function appendTableRows(string $targetFile, PDO $pdo, string $driver, string $table): int
    {
        $statement = $pdo->query('SELECT * FROM '.$this->quoteIdentifier($driver, $table));

        if ($statement === false) {
            throw new RuntimeException("Could not read rows from table '{$table}'.");
        }

        $insertHeader = null;
        $batch = [];
        $count = 0;

        while (($row = $statement->fetch(PDO::FETCH_ASSOC)) !== false) {
            $count++;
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
                $this->writeBackupBytes($targetFile, $insertHeader.implode(",\n", $batch).";\n", true);
                $batch = [];
            }
        }

        if ($batch !== [] && $insertHeader !== null) {
            $this->writeBackupBytes($targetFile, $insertHeader.implode(",\n", $batch).";\n", true);
        }

        if ($insertHeader !== null) {
            $this->writeBackupBytes($targetFile, "\n", true);
        }

        return $count;
    }

    private function writeBackupBytes(string $file, string $contents, bool $append = false): void
    {
        $written = $append ? File::append($file, $contents) : File::put($file, $contents);
        if ($written !== strlen($contents)) {
            throw new RuntimeException('Could not write complete database backup.');
        }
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
        $prunedCount = 0;

        foreach (File::files($dir) as $file) {
            $path = $file->getPathname();
            if (! DatabaseBackupSet::isManagedPayload($path) || $file->getMTime() >= $cutoff) {
                continue;
            }
            // Retention is based on the payload timestamp. Keep new payloads
            // and both companions together, regardless of companion age.
            if (! File::delete($path)) {
                $this->warn('Could not prune backup: '.basename($path));

                continue;
            }
            foreach ([$path.'.sha256', $path.'.rows.json'] as $sidecar) {
                if (! is_link($sidecar) && File::isFile($sidecar) && ! File::delete($sidecar)) {
                    $this->warn('Could not prune backup companion: '.basename($sidecar));
                }
            }
            $prunedCount++;
        }

        if ($prunedCount > 0) {
            $this->line("<info>ℹ️</info> Pruned {$prunedCount} old backup sets older than {$days} days.");
        }
    }

    protected function verifyBackups(string $dir): int
    {
        $this->info("Verifying existing backup sets in: {$dir}");
        $verified = 0;
        $failed = 0;

        foreach (File::files($dir) as $file) {
            $path = $file->getPathname();
            if (! DatabaseBackupSet::isManagedPayload($path)) {
                continue;
            }
            if (! DatabaseBackupSet::checksumMatches($path) || File::size($path) === 0) {
                $this->error('CORRUPT '.basename($path).' [Missing or invalid checksum/payload]');
                $failed++;

                continue;
            }
            if (DatabaseBackupSet::rowCounts($path) === null) {
                $this->error('INCOMPLETE '.basename($path).' [Missing or invalid row-count manifest]');
                $failed++;

                continue;
            }
            $this->line('<info>PASS</info> '.basename($path).' [Checksum and manifest valid; restore not performed]');
            $verified++;
        }

        if ($verified === 0) {
            $this->error('No complete backup sets verified.');
        }

        $this->table(['Metric', 'Count'], [
            ['Verified Backup Sets', $verified],
            ['Failed / Corrupt / Incomplete', $failed],
        ]);

        return $verified > 0 && $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
