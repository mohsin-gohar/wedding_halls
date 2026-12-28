<?php

namespace App\Console\Commands;

use App\Support\BackupSnapshotManifest;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Throwable;

class EnsureDailyEncryptedBackup extends Command
{
    protected $signature = 'backup:ensure-daily {--destination= : Backup directory}';

    protected $description = 'Ensure a verified encrypted database backup exists for today after 02:00 UTC';

    public function handle(): int
    {
        // The wrapper may create the backup directory and lock before the
        // nested database backup command runs. Do not leak the mask to other
        // in-process scheduler callbacks.
        $previousMask = umask(0077);
        try {
            return $this->ensureDailyBackup();
        } finally {
            umask($previousMask);
        }
    }

    private function ensureDailyBackup(): int
    {
        $now = now('UTC');
        $due = $now->copy()->startOfDay()->addHours(2);
        if ($now->lt($due)) {
            return self::SUCCESS;
        }

        $directory = $this->option('destination') ?: storage_path('app/backups');
        File::ensureDirectoryExists($directory, 0750, true);

        // The local lock is released by the OS if a worker dies. It does not
        // depend on a scheduler cache reservation surviving until tomorrow.
        $lock = fopen($directory.'/.daily-backup.lock', 'c');
        if ($lock === false) {
            $this->error('Unable to open daily backup lock.');

            return self::FAILURE;
        }

        try {
            if (! flock($lock, LOCK_EX | LOCK_NB)) {
                $this->line('Another daily backup is in progress.');

                return self::SUCCESS;
            }

            if ($this->hasVerifiedArchive($directory, $due->getTimestamp())) {
                $this->line('Today’s encrypted backup already exists.');

                return self::SUCCESS;
            }

            $status = $this->call('backup:database', [
                '--destination' => $directory,
                '--encrypt' => true,
            ]);

            if ($status !== self::SUCCESS || ! $this->hasVerifiedArchive($directory, $due->getTimestamp())) {
                $this->error('Daily encrypted backup is not yet verified; the next scheduler tick can retry.');

                return self::FAILURE;
            }

            return self::SUCCESS;
        } catch (Throwable $e) {
            report($e);

            return self::FAILURE;
        } finally {
            fclose($lock);
        }
    }

    private function hasVerifiedArchive(string $directory, int $due): bool
    {
        foreach (File::files($directory) as $file) {
            if ($file->isLink() || ! preg_match('/^backup_.+\.sql\.enc$/D', $file->getFilename()) || $file->getMTime() < $due || $file->getSize() < 71) {
                continue;
            }

            $path = $file->getPathname();
            if (! File::isFile($path.'.sha256') || BackupSnapshotManifest::read($path.'.rows.json') === null) {
                continue;
            }

            $stream = fopen($path, 'rb');
            if ($stream === false) {
                continue;
            }
            try {
                if (fread($stream, 7) !== 'ENC:v2:') {
                    continue;
                }
            } finally {
                fclose($stream);
            }

            $expected = trim(explode(' ', File::get($path.'.sha256'))[0] ?? '');
            $actual = hash_file('sha256', $path);
            if (is_string($actual) && hash_equals($expected, $actual)) {
                return true;
            }
        }

        return false;
    }
}
