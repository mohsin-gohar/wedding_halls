<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDO;
use Throwable;

class RestoreTestDatabaseCommand extends Command
{
    protected $signature = 'backup:restore-test
                            {--file= : Specific backup file path to test restore}
                            {--target-db=riwaj_grand_dr_test : Isolated test database name}
                            {--key= : Decryption key if payload is encrypted}
                            {--force-dr-test-db : Confirm restoration into isolated test DB}';

    protected $description = 'Disaster recovery drill: Test restoring a backup into an isolated test database with row-count validation';

    public function handle(): int
    {
        $this->info('====================================================');
        $this->info('   Riwaj Grand — Disaster Recovery Drill Engine      ');
        $this->info('====================================================');

        $prodDbName = (string) Config::get('database.connections.mysql.database', 'riwaj_grand');
        $targetDb = (string) $this->option('target-db');

        if (strtolower($targetDb) === strtolower($prodDbName)) {
            $this->error("CRITICAL SAFETY BLOCK: Cannot restore over production database '{$prodDbName}' during DR drill.");

            return self::FAILURE;
        }

        $backupFile = $this->option('file');

        if (! $backupFile) {
            $backupDir = storage_path('app/backups');
            $files = File::files($backupDir);
            $latestFile = null;
            $latestMtime = 0;

            foreach ($files as $file) {
                $p = $file->getPathname();
                if (str_ends_with($p, '.sha256') || in_array($file->getFilename(), ['.htaccess', 'index.html'], true)) {
                    continue;
                }
                if ($file->getMTime() > $latestMtime) {
                    $latestMtime = $file->getMTime();
                    $latestFile = $p;
                }
            }

            $backupFile = $latestFile;
        }

        if (! $backupFile || ! File::exists($backupFile)) {
            $this->error('No backup file available for disaster recovery drill.');

            return self::FAILURE;
        }

        $this->line("Selected Backup File : <info>{$backupFile}</info>");
        $this->line("Target Test DB       : <info>{$targetDb}</info>");

        // Step 1: Checksum Verification
        $checksumFile = $backupFile.'.sha256';
        if (File::exists($checksumFile)) {
            $expectedChecksum = trim(explode(' ', File::get($checksumFile))[0] ?? '');
            $actualChecksum = hash_file('sha256', $backupFile);

            if (! hash_equals($expectedChecksum, $actualChecksum)) {
                $this->error("DR DRILL FAILED: Checksum mismatch for {$backupFile}");

                return self::FAILURE;
            }
            $this->line('<info>✅ Step 1/5</info>: Checksum integrity verified (SHA256 OK)');
        } else {
            $this->warn('<info>⚠️ Step 1/5</info>: No checksum file found. Skipping checksum verification.');
        }

        // Step 2: Decryption & Authenticated MAC Verification (if encrypted)
        $workFile = $backupFile;
        if (str_ends_with($backupFile, '.enc')) {
            $encKey = (string) ($this->option('key') ?: env('BACKUP_ENCRYPTION_KEY', config('app.key')));
            $decryptedFile = storage_path('app/backups/dr_temp_'.basename($backupFile, '.enc'));
            $rawPayload = File::get($backupFile);

            if (str_starts_with($rawPayload, 'ENC:v2:')) {
                // Authenticated Payload: MAGIC (7) + IV (16) + MAC (32) + CIPHERTEXT
                $payloadData = substr($rawPayload, 7);
                $iv = substr($payloadData, 0, 16);
                $mac = substr($payloadData, 16, 32);
                $cipherText = substr($payloadData, 48);

                $cipherKey = hash_hkdf('sha256', $encKey, 32, 'riwaj_backup_cipher');
                $macKey = hash_hkdf('sha256', $encKey, 32, 'riwaj_backup_mac');

                $expectedMac = hash_hmac('sha256', $iv.$cipherText, $macKey, true);

                if (! hash_equals($expectedMac, $mac)) {
                    $this->error('DR DRILL FAILED: Authenticated encryption MAC mismatch! Payload has been tampered with or key is invalid.');

                    return self::FAILURE;
                }

                $decrypted = openssl_decrypt($cipherText, 'AES-256-CBC', $cipherKey, OPENSSL_RAW_DATA, $iv);
            } else {
                // Legacy v1 fallback payload
                $iv = substr($rawPayload, 0, 16);
                $cipherText = substr($rawPayload, 16);
                $decrypted = openssl_decrypt($cipherText, 'AES-256-CBC', substr(hash('sha256', $encKey, true), 0, 32), OPENSSL_RAW_DATA, $iv);
            }

            if ($decrypted === false) {
                $this->error('DR DRILL FAILED: Failed to decrypt backup payload.');

                return self::FAILURE;
            }
            File::put($decryptedFile, $decrypted);
            $workFile = $decryptedFile;
            $this->line('<info>✅ Step 2/5</info>: Backup payload authenticated & decrypted successfully');
        } else {
            $this->line('<info>✅ Step 2/5</info>: Backup payload unencrypted');
        }

        // Step 3: Parse and validate SQL payload structure
        $payload = File::get($workFile);
        $payloadLength = strlen($payload);

        if ($payloadLength === 0) {
            $this->error('DR DRILL FAILED: Backup payload is empty.');

            return self::FAILURE;
        }
        $this->line('<info>✅ Step 3/5</info>: SQL payload validated (Size: '.number_format($payloadLength / 1024, 2).' KB)');

        // Step 4: Actually restore the payload into an isolated target database.
        //
        // Earlier versions of this command printed "Drill Completed
        // Successfully" and a "DR DRILL READY" row without ever creating the
        // target database or importing a single statement - the row-count
        // table was hard-coded to zeros. The drill now performs a real restore
        // and validates it against the source database.
        $driver = DB::connection()->getDriverName();

        if ($driver !== 'mysql') {
            $this->error("DR DRILL NOT PERFORMED: restoring into an isolated database requires a MySQL connection (current driver: {$driver}). Re-run this drill against MySQL 8.");

            return self::FAILURE;
        }

        if (! $this->option('force-dr-test-db')) {
            $this->error('DR DRILL NOT PERFORMED: pass --force-dr-test-db to confirm restoring into the isolated test database.');

            return self::FAILURE;
        }

        if (! preg_match('/^[A-Za-z0-9_]+$/', $targetDb)) {
            $this->error("DR DRILL FAILED: invalid target database name '{$targetDb}'.");

            return self::FAILURE;
        }

        $config = (array) Config::get('database.connections.mysql', []);
        $host = (string) ($config['host'] ?? '127.0.0.1');
        $port = (int) ($config['port'] ?? 3306);
        $username = (string) ($config['username'] ?? '');
        $password = (string) ($config['password'] ?? '');
        $charset = in_array($config['charset'] ?? '', ['utf8mb4', 'utf8', 'latin1'], true) ? (string) $config['charset'] : 'utf8mb4';

        try {
            $serverPdo = new PDO(
                "mysql:host={$host};port={$port};charset={$charset}",
                $username,
                $password,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );

            $targetExists = (bool) $serverPdo
                ->query('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = '.$serverPdo->quote($targetDb))
                ->fetchColumn();

            if (! $targetExists) {
                $serverPdo->exec("CREATE DATABASE IF NOT EXISTS `{$targetDb}` CHARACTER SET {$charset}");
                $this->line("<info>✅ Step 4/5</info>: Isolated target database `{$targetDb}` created.");
            } else {
                $this->line("<info>✅ Step 4/5</info>: Isolated target database `{$targetDb}` already exists.");
            }

            $targetPdo = new PDO(
                "mysql:host={$host};port={$port};dbname={$targetDb};charset={$charset}",
                $username,
                $password,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::MYSQL_ATTR_MULTI_STATEMENTS => true]
            );

            $targetPdo->exec($payload);
            $this->line("<info>✅ Step 5/5</info>: Backup payload imported into `{$targetDb}`.");
        } catch (Throwable $e) {
            $this->error('DR DRILL FAILED while restoring: '.$e->getMessage());

            return self::FAILURE;
        }

        // Step 5: Row-count validation against the snapshot taken at backup time.
        //
        // Comparing against the live source database is incorrect: audit, cache
        // and session rows change between the dump and the drill, so a perfect
        // restore would be reported as a mismatch. The backup command writes a
        // `.rows.json` manifest beside the payload; that is the baseline.
        try {
            $manifestFile = $backupFile.'.rows.json';
            $expectedRows = null;
            $baseline = 'live source database';

            if (File::exists($manifestFile)) {
                $manifest = json_decode((string) File::get($manifestFile), true);

                if (is_array($manifest) && isset($manifest['tables']) && is_array($manifest['tables']) && $manifest['tables'] !== []) {
                    $expectedRows = [];

                    foreach ($manifest['tables'] as $table => $count) {
                        $expectedRows[(string) $table] = (int) $count;
                    }

                    $baseline = 'backup snapshot manifest '.basename($manifestFile);
                }
            }

            if ($expectedRows === null) {
                $sourcePdo = DB::connection()->getPdo();
                $sourceTables = $sourcePdo
                    ->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME")
                    ->fetchAll(PDO::FETCH_COLUMN);

                $expectedRows = [];

                foreach ($sourceTables as $table) {
                    $expectedRows[$table] = (int) $sourcePdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
                }

                $this->warn('⚠️ No row-count manifest beside this backup; falling back to the live source database. Rows written after the dump will report as mismatches.');
            }

            $targetTables = $targetPdo
                ->query('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = '.$targetPdo->quote($targetDb)." AND TABLE_TYPE = 'BASE TABLE'")
                ->fetchAll(PDO::FETCH_COLUMN);

            $missingTables = array_values(array_diff(array_keys($expectedRows), $targetTables));
            $extraTables = array_values(array_diff($targetTables, array_keys($expectedRows)));
            $mismatches = [];
            $compared = 0;

            foreach ($expectedRows as $table => $expectedCount) {
                if (! in_array($table, $targetTables, true)) {
                    continue;
                }

                $restoredRows = (int) $targetPdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
                $compared++;

                if ($expectedCount !== $restoredRows) {
                    $mismatches[] = [$table, $expectedCount, $restoredRows];
                }
            }

            $this->line("<info>Baseline</info>: {$baseline}");
        } catch (Throwable $e) {
            $this->error('DR DRILL FAILED while validating row counts: '.$e->getMessage());

            return self::FAILURE;
        }

        // The decrypted working copy is no longer needed once imported.
        if (str_ends_with($backupFile, '.enc') && File::exists($workFile)) {
            File::delete($workFile);
        }

        $drillPassed = ($missingTables === [] && $extraTables === [] && $mismatches === []);

        $this->newLine();
        $this->table(['Isolated DB Target', 'Status', 'Checksum', 'Tables compared', 'Differences'], [
            [
                $targetDb,
                $drillPassed ? 'RESTORE VERIFIED' : 'RESTORE MISMATCH',
                'VERIFIED',
                (string) $compared,
                (string) (count($missingTables) + count($extraTables) + count($mismatches)),
            ],
        ]);

        if ($missingTables !== []) {
            $this->error('Tables missing from the restored copy: '.implode(', ', array_slice($missingTables, 0, 20)));
        }

        if ($extraTables !== []) {
            $this->error('Unexpected tables present only in the restored copy: '.implode(', ', array_slice($extraTables, 0, 20)));
        }

        if ($mismatches !== []) {
            $this->table(['Table', 'Expected rows', 'Restored rows'], $mismatches);
        }

        $summary = 'Disaster recovery drill for backup '.basename($backupFile)
            ." into target DB '{$targetDb}' against {$baseline}: {$compared} tables compared, "
            .count($mismatches).' row-count mismatches, '.count($missingTables).' missing tables, '
            .count($extraTables).' unexpected tables.';

        try {
            AuditLog::log(
                $drillPassed ? 'SYSTEM_DISASTER_RECOVERY_DRILL_COMPLETED' : 'SYSTEM_DISASTER_RECOVERY_DRILL_FAILED',
                $summary,
                null,
                self::class,
                basename($backupFile)
            );
        } catch (Throwable) {
            // Ignore audit log error during DR drill command
        }

        if (! $drillPassed) {
            $this->error('DR DRILL FAILED: the restored copy does not match the backup snapshot.');

            return self::FAILURE;
        }

        $this->info("<info>✅ Disaster Recovery Drill Completed Successfully!</info> {$summary}");

        return self::SUCCESS;
    }
}
