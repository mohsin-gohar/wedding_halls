<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Throwable;

class HostingerDeployCommand extends Command
{
    protected $signature = 'hostinger:setup
                            {--dry-run : Preview setup without changing files, migrations, or caches}
                            {--skip-migrate : Skip database migrations during setup}';

    protected $description = 'Prepare storage, migrations and Laravel caches for Hostinger';

    public function handle(): int
    {
        $preview = (bool) $this->option('dry-run');
        $target = storage_path('app/public');
        $link = public_path('storage');
        $hot = public_path('hot');

        if ($preview) {
            $this->info('Hostinger preflight (read-only preview).');
        }

        foreach ([
            storage_path() => 0775,
            storage_path('framework/cache') => 0775,
            storage_path('framework/sessions') => 0775,
            storage_path('framework/views') => 0775,
            storage_path('logs') => 0775,
            $this->laravel->bootstrapPath('cache') => 0775,
            $target => 0755,
        ] as $directory => $mode) {
            if (! $this->prepareDirectory($directory, $mode, $preview)) {
                return self::FAILURE;
            }
        }

        // An ordinary directory, a dangling link or a link outside the real
        // public disk must never be accepted (or replaced automatically).
        $hasLink = is_link($link);
        if (($hasLink || File::exists($link)) && ! $this->validStorageLink($link, $target)) {
            $this->error("Storage path must be a symlink to {$target}; inspect {$link} manually.");

            return self::FAILURE;
        }

        if (File::exists($hot) || is_link($hot)) {
            if ($preview) {
                $this->line("Would remove Vite development marker: {$hot}");
            } elseif (! File::delete($hot)) {
                $this->error("Could not remove Vite development marker: {$hot}");

                return self::FAILURE;
            }
        }

        if ($preview) {
            if (! $hasLink) {
                $this->line('Would run: php artisan storage:link');
            }
            $this->line($this->option('skip-migrate') ? 'Would skip migrations.' : 'Would run: php artisan migrate --force');
            $this->line('Would clear and rebuild config, routes, views and events caches.');
            $this->info('Preview finished; no setup actions ran and no deployment was verified.');

            return self::SUCCESS;
        }

        if (! $hasLink && (! $this->runArtisanStep('storage:link') || ! $this->validStorageLink($link, $target))) {
            $this->error("Public storage symlink was not created correctly: {$link}");

            return self::FAILURE;
        }

        if ($this->option('skip-migrate')) {
            $this->line('Skipping migrations (--skip-migrate).');
        } elseif (! $this->runArtisanStep('migrate', ['--force' => true])) {
            return self::FAILURE;
        }

        // Demo provisioning is deliberately excluded from this command.
        foreach (['optimize:clear', 'config:cache', 'route:cache', 'view:cache', 'event:cache'] as $command) {
            if (! $this->runArtisanStep($command)) {
                return self::FAILURE;
            }
        }

        $this->info('Hostinger application setup finished. Verify the URL, workers and integrations separately.');

        return self::SUCCESS;
    }

    private function prepareDirectory(string $directory, int $mode, bool $preview): bool
    {
        if (! File::isDirectory($directory)) {
            if (File::exists($directory) || is_link($directory)) {
                $this->error("Expected a directory at {$directory}.");

                return false;
            }

            if ($preview) {
                $this->line("Would create directory: {$directory}");

                return true;
            }

            try {
                File::makeDirectory($directory, $mode, true);
            } catch (Throwable $e) {
                $this->error("Could not create {$directory}: ".$e->getMessage());

                return false;
            }
        }

        clearstatcache(true, $directory);
        if (File::isDirectory($directory) && is_writable($directory)) {
            return true;
        }

        if ($preview) {
            $this->line("Would check and repair write permissions: {$directory}");

            return true;
        }

        if (File::isDirectory($directory) && @chmod($directory, $mode)) {
            clearstatcache(true, $directory);
            if (is_writable($directory)) {
                return true;
            }
        }

        $this->error("Directory is not writable by the PHP CLI user: {$directory}");

        return false;
    }

    private function validStorageLink(string $link, string $target): bool
    {
        clearstatcache(true);
        $expected = realpath($target);

        return is_link($link) && $expected !== false && is_dir($expected) && realpath($link) === $expected;
    }

    private function runArtisanStep(string $command, array $arguments = []): bool
    {
        try {
            $exitCode = $this->call($command, $arguments);
        } catch (Throwable $e) {
            $this->error("php artisan {$command} failed: ".$e->getMessage());

            return false;
        }

        if ($exitCode !== self::SUCCESS) {
            $this->error("php artisan {$command} failed (exit {$exitCode}).");

            return false;
        }

        return true;
    }
}
