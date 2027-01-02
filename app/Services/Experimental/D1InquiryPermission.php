<?php

namespace App\Services\Experimental;

use App\Http\Controllers\ListingInquiryInboxController;
use App\Models\User;
use App\Support\TenantAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * One narrowly scoped, additional QA authorization decision.
 * Native Laravel authentication, MFA, permissions, tenant and resource
 * filters remain authoritative. This does not replace the DB or grant access.
 */
final class D1InquiryPermission
{
    public function enforce(Request $request, User $user): void
    {
        if (config('d1_qa.principal_enabled') !== true) {
            return;
        }

        // No live or non-loopback transport, even if configuration is edited.
        abort_unless(app()->environment('testing'), 503);
        abort_unless($request->routeIs('vendor.listing-inquiries')
            && $request->user() === $user
            && ListingInquiryInboxController::canAccess($user)
            && $user->tenant?->is_active
            && ! TenantAccess::isLocked($user->tenant)
            && $user->two_factor_enabled
            && $request->session()->get('2fa_verified') === $user->id, 403);

        $origin = config('d1_qa.principal_origin');
        $key = config('d1_qa.principal_signing_key');
        abort_unless(is_string($origin)
            && preg_match('#^http://127\\.0\\.0\\.1:([1-9][0-9]{0,4})$#D', $origin, $match)
            && (int) $match[1] <= 65535
            && is_string($key) && preg_match('/^[a-fA-F0-9]{64}$/D', $key), 503);

        $path = '/internal/v1/authorize-principal';
        try {
            require_once base_path('experiments/cloudflare-d1/bridge-signer.php');

            $body = json_encode([
                'userId' => $user->id,
                'scope' => 'tenant',
                'tenantId' => (string) $user->tenant_id,
                'locationId' => null, // native controller denies branch-scoped staff
                'permission' => 'leads.view',
            ], JSON_THROW_ON_ERROR);
            $headers = \RiwajD1BridgeSigner::sign($key, 'backend', $path, $body, time(), bin2hex(random_bytes(16)));
            $response = Http::withHeaders($headers)
                ->withOptions(['allow_redirects' => false, 'proxy' => ''])
                ->connectTimeout(1)->timeout(2)
                ->withBody($body, 'application/json')->post($origin.$path);

            $result = $response->status() === 200 && strlen($response->body()) <= 1024 ? $response->json() : null;
        } catch (Throwable) {
            // Do not report exceptions containing private transport details.
            $result = null;
        }

        if ($result === ['code' => 'ok', 'data' => ['allowed' => true]]) {
            return;
        }

        abort($result === ['code' => 'ok', 'data' => ['allowed' => false]] ? 403 : 503);
    }
}
