<?php

namespace Tests\Feature;

use App\Services\Monitoring\ErrorReporter;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class ErrorMonitoringTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'monitoring.enabled' => true,
            'monitoring.webhook_url' => 'https://monitor.test/events',
            'monitoring.webhook_secret' => 'test-secret',
            'monitoring.timeout' => 1,
            'monitoring.release' => 'test-release',
        ]);
    }

    public function test_server_errors_are_posted_with_an_hmac_signature(): void
    {
        Http::fake();

        Route::get('/__monitoring-probe', function () {
            throw new RuntimeException('Database exploded');
        });

        $this->get('/__monitoring-probe')->assertStatus(500);

        Http::assertSent(function (Request $request) {
            $body = $request->body();
            $data = json_decode($body, true);

            return $request->url() === 'https://monitor.test/events'
                && $request->method() === 'POST'
                && $request->hasHeader('X-Riwaj-Signature', 'sha256='.hash_hmac('sha256', $body, 'test-secret'))
                && $data['event'] === 'exception'
                && $data['severity'] === 'error'
                && $data['release'] === 'test-release'
                && $data['exception']['class'] === RuntimeException::class
                && $data['exception']['message'] === 'Database exploded';
        });
    }

    public function test_expected_client_errors_are_not_reported(): void
    {
        Http::fake();

        app(ErrorReporter::class)->report(new NotFoundHttpException('missing page'));

        Http::assertNothingSent();
    }

    public function test_monitoring_is_disabled_by_default(): void
    {
        config([
            'monitoring.enabled' => false,
            'monitoring.webhook_url' => 'https://monitor.test/events',
        ]);
        Http::fake();

        app(ErrorReporter::class)->report(new RuntimeException('should not leave the process'));

        Http::assertNothingSent();
    }

    public function test_sensitive_values_are_redacted_from_the_message(): void
    {
        Http::fake();

        app(ErrorReporter::class)->report(new RuntimeException(
            'Login failed password=SuperSecret123 for owner@example.com with Bearer abc.def.ghi'
        ));

        Http::assertSent(function (Request $request) {
            $message = json_decode($request->body(), true)['exception']['message'] ?? '';

            return ! str_contains($message, 'SuperSecret123')
                && ! str_contains($message, 'owner@example.com')
                && ! str_contains($message, 'abc.def.ghi')
                && str_contains($message, '[REDACTED]')
                && str_contains($message, '[email]');
        });
    }
}
