<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductionReadinessEndpointTest extends TestCase
{
    use RefreshDatabase;

    public function test_readiness_probe_checks_dependencies_and_returns_no_internal_details(): void
    {
        config(['booking.lock_store' => 'database']);
        Storage::fake('local');

        $this->getJson('/ready')
            ->assertOk()
            ->assertExactJson(['status' => 'ready']);
    }

    public function test_production_template_keeps_temporary_uploads_on_the_private_disk(): void
    {
        $template = file_get_contents(base_path('.env.production.example'));

        $this->assertIsString($template);
        $this->assertStringContainsString('LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK=local', $template);
        $this->assertSame('local', config('livewire.temporary_file_upload.disk'));
        $this->assertSame(storage_path('app/private'), config('filesystems.disks.local.root'));
    }

    public function test_livewire_temporary_upload_limit_matches_the_50_mb_media_contract(): void
    {
        $this->assertSame(
            ['required', 'file', 'max:51200'],
            config('livewire.temporary_file_upload.rules')
        );
    }

    public function test_readiness_probe_returns_generic_503_when_a_dependency_fails(): void
    {
        $originalDatabase = config('database.default');
        config([
            'session.driver' => 'database',
            'session.connection' => 'readiness_unavailable',
            'cache.default' => 'database',
            'booking.lock_store' => 'database',
            'database.default' => 'readiness_unavailable',
            'database.connections.readiness_unavailable' => [
                'driver' => 'sqlite',
                'database' => database_path('nonexistent-readiness-fixture.sqlite'),
            ],
        ]);

        try {
            $this->withCookie(config('session.cookie'), 'previous-web-session')
                ->getJson('/ready')
                ->assertStatus(503)
                ->assertExactJson(['status' => 'not_ready'])
                ->assertHeaderMissing('Set-Cookie')
                ->assertDontSee('nonexistent-readiness-fixture.sqlite');

            $this->get('/up')->assertOk();
        } finally {
            config(['database.default' => $originalDatabase]);
        }
    }

    public function test_readiness_rate_limit_does_not_consume_a_second_database_request(): void
    {
        $cachePath = Storage::fake('local')->path(uniqid('readiness-rate-limit-', true));
        config([
            'rate-limits.readiness_per_minute' => 1,
            'cache.stores.file.path' => $cachePath,
            'cache.stores.file.lock_path' => $cachePath,
        ]);
        DB::shouldReceive('select')->once()->with('SELECT 1')->andThrow(new \RuntimeException);

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.101']);
        $this->getJson('/ready')->assertStatus(503);
        $this->getJson('/ready')
            ->assertStatus(429)
            ->assertExactJson(['status' => 'rate_limited'])
            ->assertHeader('Retry-After');
    }
}
