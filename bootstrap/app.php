<?php

use App\Http\Controllers\ReadinessController;
use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\CaptureAttribution;
use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\EnsurePortalRole;
use App\Http\Middleware\EnsureSubscriptionActive;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\EnsureTenantStaff;
use App\Http\Middleware\ForceHttps;
use App\Http\Middleware\ResolveTenantBrand;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\TwoFactorAuth;
use App\Services\Monitoring\ErrorReporter;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // Health checks must not start a DB-backed web session or rate limiter.
            Route::get('/ready', ReadinessController::class)
                ->middleware([ForceHttps::class, SecurityHeaders::class])
                ->name('health.ready');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Honor forwarded HTTPS/client information only from explicitly
        // trusted reverse proxies. Docker Compose trusts only the fixed Nginx address on its private bridge;
        // shared hosting should list only its actual trusted proxy CIDRs.
        $trustedProxies = array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('TRUSTED_PROXIES', ''))
        )));
        $middleware->trustProxies(at: $trustedProxies ?: null);

        // Stateless API surface is rate limited (60 req/min per token/IP).
        $middleware->throttleApi();

        // Only machine-to-machine surfaces are CSRF-exempt. Native login
        // forms include @csrf, and Livewire's update endpoint is protected.
        $middleware->validateCsrfTokens(except: [
            'webhooks/*',
            'api/*',
            'mcp', // Public read-only Streamable HTTP endpoint; origin-checked in its controller.
        ]);

        // Wrap redirects and access-denied responses in the same security
        // headers as ordinary pages; enforce HTTPS before other web work.
        $middleware->web(prepend: [
            SecurityHeaders::class,
            ForceHttps::class,
            CaptureAttribution::class,
        ]);

        $middleware->web(append: [
            EnsureActiveAccount::class,
            EnsureSubscriptionActive::class,
            TwoFactorAuth::class,
            ResolveTenantBrand::class,
        ]);

        $middleware->alias([
            'tenant.staff' => EnsureTenantStaff::class,
            'portal.role' => EnsurePortalRole::class,
            'super.admin' => EnsureSuperAdmin::class,
            'auth.api' => AuthenticateApiToken::class,
            '2fa' => TwoFactorAuth::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Deliver unhandled 5xx errors to the configured monitoring webhook.
        // Client errors (404/403/422/429) are filtered inside the reporter.
        $exceptions->report(function (Throwable $e) {
            app(ErrorReporter::class)->report($e);
        });

        $exceptions->render(function (ThrottleRequestsException $e, $request) {
            $headers = $e->getHeaders();
            $retryAfter = (int) ($headers['Retry-After'] ?? 60);

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Aap website ko bar bar reload nahi kar saktay. Baraye meherbani thori der intezar karein.',
                    'retry_after' => $retryAfter,
                ], 429, $headers);
            }

            return response()->view('errors.429', [
                'retryAfter' => $retryAfter,
                'exception' => $e,
            ], 429, $headers);
        });
    })->create();
