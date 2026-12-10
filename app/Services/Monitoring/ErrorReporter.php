<?php

namespace App\Services\Monitoring;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Dependency-free error monitoring.
 *
 * The repository intentionally does not ship the Sentry SDK (adding a package
 * would require a composer.json change and an external account). Instead,
 * unhandled server errors can be delivered to any JSON webhook. Client-side
 * errors are filtered so alerting stays actionable.
 */
class ErrorReporter
{
    public function report(Throwable $e): void
    {
        $url = (string) config('monitoring.webhook_url');

        if (! config('monitoring.enabled') || $url === '') {
            return;
        }

        if ($this->isExpectedClientError($e)) {
            return;
        }

        try {
            $payload = $this->payload($e);
            $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            if ($json === false) {
                return;
            }

            $headers = [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ];

            $secret = (string) config('monitoring.webhook_secret');
            if ($secret !== '') {
                $headers['X-Riwaj-Signature'] = 'sha256='.hash_hmac('sha256', $json, $secret);
            }

            $response = Http::withHeaders($headers)
                ->withBody($json, 'application/json')
                ->timeout(max(1, (int) config('monitoring.timeout', 3)))
                ->send('POST', $url);

            if (! $response->successful()) {
                Log::warning('Error monitoring webhook rejected the event.', [
                    'status' => $response->status(),
                ]);
            }
        } catch (Throwable $reportingFailure) {
            // Monitoring must never break the request or recurse.
            Log::warning('Error monitoring webhook delivery failed.', [
                'error' => $reportingFailure->getMessage(),
            ]);
        }
    }

    private function isExpectedClientError(Throwable $e): bool
    {
        if ($e instanceof ValidationException
            || $e instanceof AuthenticationException
            || $e instanceof AuthorizationException
            || $e instanceof ModelNotFoundException
            || $e instanceof NotFoundHttpException
            || $e instanceof ThrottleRequestsException) {
            return true;
        }

        if ($e instanceof HttpExceptionInterface && $e->getStatusCode() < 500) {
            return true;
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Throwable $e): array
    {
        $request = request();
        $user = $request?->user();

        return [
            'event' => 'exception',
            'service' => config('monitoring.service'),
            'environment' => app()->environment(),
            'release' => config('monitoring.release'),
            'timestamp' => now()->toIso8601String(),
            'severity' => 'error',
            'fingerprint' => sha1(get_class($e).'|'.$e->getFile().'|'.$e->getLine()),
            'exception' => [
                'class' => get_class($e),
                'message' => Str::limit($this->redact($e->getMessage()), 1000),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => collect($e->getTrace())
                    ->take(15)
                    ->map(fn (array $frame) => trim(
                        ($frame['file'] ?? '?').':'.($frame['line'] ?? '?').
                        ' '.($frame['class'] ?? '').($frame['type'] ?? '').($frame['function'] ?? '')
                    ))
                    ->values()
                    ->all(),
            ],
            'request' => $request ? [
                'method' => $request->method(),
                'path' => '/'.ltrim($request->path(), '/'),
                'route' => $request->route()?->getName(),
                'ip' => $request->ip(),
                'user_id' => $user?->getAuthIdentifier(),
                'tenant_id' => $user?->tenant_id,
            ] : null,
        ];
    }

    private function redact(string $message): string
    {
        $message = preg_replace(
            '/(password|passwd|secret|token|authorization|api[_-]?key)\s*[=:]\s*\S+/i',
            '$1=[REDACTED]',
            $message
        ) ?? $message;

        $message = preg_replace('/Bearer\s+[A-Za-z0-9\-._~+\/]+=*/i', 'Bearer [REDACTED]', $message) ?? $message;

        return preg_replace(
            '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i',
            '[email]',
            $message
        ) ?? $message;
    }
}
