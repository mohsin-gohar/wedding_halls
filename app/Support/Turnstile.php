<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class Turnstile
{
    public const MESSAGE = 'Security verification failed. Please complete the check and try again.';

    public static function enabled(): bool
    {
        return (bool) config('services.turnstile.enabled', false);
    }

    public static function ready(): bool
    {
        $siteKey = config('services.turnstile.site_key');
        $secret = config('services.turnstile.secret_key');
        $hostname = config('services.turnstile.hostname');

        if (! is_string($siteKey) || trim($siteKey) === ''
            || ! is_string($secret) || trim($secret) === ''
            || ! is_string($hostname) || ! filter_var($hostname, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            || ! str_contains($hostname, '.')) {
            return false;
        }

        // Cloudflare's public dummy keys must never protect a production form.
        if (app()->isProduction() && (preg_match('/^[123]x0+[A-Z]{2}$/', $siteKey) || preg_match('/^[123]x0+[A-Z]{2}$/', $secret))) {
            return false;
        }

        return true;
    }

    public static function verify(mixed $token, string $action): bool
    {
        if (! self::enabled()) {
            return true;
        }

        if (! self::ready() || ! is_string($token) || $token === '' || strlen($token) > 2048) {
            return false;
        }

        try {
            // Refuse concurrent and repeated redemptions even before provider
            // redemption state converges. Store only a digest, not the token.
            if (! Cache::add('turnstile:'.hash('sha256', $token), true, 300)) {
                return false;
            }

            $response = Http::asForm()->connectTimeout(2)->timeout(5)
                ->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                    'secret' => config('services.turnstile.secret_key'),
                    'response' => $token,
                ]);

            return $response->successful()
                && $response->json('success') === true
                && $response->json('hostname') === config('services.turnstile.hostname')
                && $response->json('action') === $action;
        } catch (Throwable) {
            // Never log exception context: it could contain the submitted token
            // or server-only service secret. Outages fail closed when enabled.
            return false;
        }
    }
}
