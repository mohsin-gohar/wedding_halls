<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Console\Command\Command;
use Tests\TestCase;

class HostingerDeployCommandTest extends TestCase
{
    private string $fixture;

    private array $stepsRun = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->fixture = sys_get_temp_dir().'/riwaj-hostinger-test-'.Str::uuid();
        File::makeDirectory($this->fixture.'/public', 0700, true);
        $this->app->usePublicPath($this->fixture.'/public');
        $this->app->useStoragePath($this->fixture.'/storage');
        $this->app->useBootstrapPath($this->fixture.'/bootstrap');

        // No child command in this fixture may run against a database or
        // modify framework caches outside these synthetic paths.
        foreach (['storage:link', 'migrate', 'optimize:clear', 'config:cache', 'route:cache', 'view:cache', 'event:cache'] as $name) {
            $this->fakeStep($name);
        }
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->fixture);

        parent::tearDown();
    }

    public function test_dry_run_does_not_remove_hot_file_create_paths_or_run_child_commands(): void
    {
        file_put_contents(public_path('hot'), 'fixture hot marker');
        File::makeDirectory(storage_path('logs'), 0700, true);
        chmod(storage_path('logs'), 0555);

        $this->artisan('hostinger:setup', ['--dry-run' => true])
            ->expectsOutputToContain('read-only preview')
            ->expectsOutputToContain('Would create directory:')
            ->expectsOutputToContain('Would run: php artisan migrate --force')
            ->expectsOutputToContain('no deployment was verified')
            ->assertSuccessful();

        $this->assertSame([], $this->stepsRun);
        $this->assertSame('fixture hot marker', file_get_contents(public_path('hot')));
        $this->assertDirectoryDoesNotExist(storage_path('framework'));
        $this->assertDirectoryDoesNotExist(storage_path('app/public'));
        $this->assertDirectoryDoesNotExist($this->fixture.'/bootstrap');
        $this->assertFileDoesNotExist(public_path('storage'));
        $this->assertSame(0555, fileperms(storage_path('logs')) & 0777);
    }

    public function test_preview_fails_for_a_conflicting_path_without_touching_it(): void
    {
        file_put_contents(public_path('storage'), 'not a symlink');

        $this->artisan('hostinger:setup', ['--dry-run' => true])
            ->expectsOutputToContain('Storage path must be a symlink')
            ->assertFailed();

        $this->assertSame('not a symlink', file_get_contents(public_path('storage')));
        $this->assertDirectoryDoesNotExist(storage_path());
        $this->assertSame([], $this->stepsRun);
    }

    public function test_nonzero_migration_stops_before_cache_steps(): void
    {
        $this->fakeStep('migrate', 23);

        $this->artisan('hostinger:setup')
            ->expectsOutputToContain('migrate failed (exit 23)')
            ->assertFailed();

        $this->assertSame(['storage:link', 'migrate'], $this->stepsRun);
        $this->assertDirectoryExists(storage_path('framework/views'));
        $this->assertSame(realpath(storage_path('app/public')), realpath(public_path('storage')));
    }

    public function test_nonzero_cache_step_stops_before_remaining_cache_steps(): void
    {
        $this->fakeStep('route:cache', 7);

        $this->artisan('hostinger:setup', ['--skip-migrate' => true])
            ->expectsOutputToContain('route:cache failed (exit 7)')
            ->assertFailed();

        $this->assertSame(['storage:link', 'optimize:clear', 'config:cache', 'route:cache'], $this->stepsRun);
    }

    public function test_success_runs_all_expected_steps_and_accepts_an_existing_link(): void
    {
        $this->artisan('hostinger:setup')
            ->expectsOutputToContain('Verify the URL, workers and integrations separately')
            ->assertSuccessful();

        $this->assertSame(['storage:link', 'migrate', 'optimize:clear', 'config:cache', 'route:cache', 'view:cache', 'event:cache'], $this->stepsRun);

        $this->stepsRun = [];
        $this->artisan('hostinger:setup', ['--skip-migrate' => true])->assertSuccessful();
        $this->assertSame(['optimize:clear', 'config:cache', 'route:cache', 'view:cache', 'event:cache'], $this->stepsRun);
    }

    private function fakeStep(string $name, int $exit = 0): void
    {
        $command = new Command($name);
        if ($name === 'migrate') {
            $command->addOption('force');
        }

        $command->setCode(function () use ($name, $exit): int {
            $this->stepsRun[] = $name;
            if ($name === 'storage:link' && $exit === 0) {
                symlink(storage_path('app/public'), public_path('storage'));
            }

            return $exit;
        });

        Artisan::registerCommand($command);
    }
}
