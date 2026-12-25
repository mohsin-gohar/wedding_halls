<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

/** Apply the same account and tenant eligibility before any web portal session is created. */
class PortalLogin
{
    public static function rejectionMessage(User $user): ?string
    {
        if ($user->status !== 'ACTIVE') {
            return 'Your account is not active. Please contact the platform administrator.';
        }

        if (! $user->isSuperAdmin() && TenantAccess::isLocked($user->tenant)) {
            return TenantAccess::lockMessage();
        }

        return null;
    }

    public static function attempt(array $credentials, bool $remember, string $throttleKey): ?string
    {
        $rejection = null;
        $authenticated = Auth::attemptWhen($credentials, function (User $user) use (&$rejection): bool {
            $rejection = self::rejectionMessage($user);

            return $rejection === null;
        }, $remember);

        if ($authenticated) {
            RateLimiter::clear($throttleKey);
            session()->regenerate();

            return null;
        }

        if ($rejection !== null) {
            // A correct credential pair for an ineligible account must not
            // establish a session, remember cookie, or leave old portal state.
            RateLimiter::clear($throttleKey);
            Auth::logout();
            session()->invalidate();
            session()->regenerateToken();

            return $rejection;
        }

        RateLimiter::hit($throttleKey, 60);

        return 'These credentials do not match our registered records.';
    }
}
