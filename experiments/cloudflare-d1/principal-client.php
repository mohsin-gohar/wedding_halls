<?php

declare(strict_types=1);

require_once __DIR__.'/bridge-signer.php';

/**
 * Off-by-default experimental backend decision adapter. Caller MUST have
 * authenticated the principal, completed required MFA and selected a trusted
 * resource scope; no controller takes these arguments from a public request.
 * Transport is supplied by a local QA harness only. No production binding.
 */
final class RiwajD1PrincipalClient
{
    public static function allows(
        bool $localQaEnabled,
        callable $transport,
        string $keyHex,
        int $authenticatedUserId,
        string $scope,
        ?string $tenantId,
        ?string $locationId,
        string $permission
    ): bool {
        if (!$localQaEnabled || $authenticatedUserId <= 0 || !in_array($scope, ['platform', 'tenant'], true)
            || ($scope === 'platform' && ($tenantId !== null || $locationId !== null))
            || ($scope === 'tenant' && ($tenantId === null || $tenantId === ''))) {
            return false;
        }
        try {
            $path = '/internal/v1/authorize-principal';
            $body = json_encode([
                'userId' => $authenticatedUserId,
                'scope' => $scope,
                'tenantId' => $tenantId,
                'locationId' => $locationId,
                'permission' => $permission,
            ], JSON_THROW_ON_ERROR);
            $headers = RiwajD1BridgeSigner::sign($keyHex, 'backend', $path, $body, time(), bin2hex(random_bytes(16)));
            $response = $transport($path, $headers, $body);
            if (!is_array($response) || ($response['status'] ?? null) !== 200
                || !is_string($response['body'] ?? null) || strlen($response['body']) > 1024) {
                return false;
            }
            return json_decode($response['body'], true, 16, JSON_THROW_ON_ERROR) === ['code'=>'ok', 'data'=>['allowed'=>true]];
        } catch (\Throwable) {
            return false;
        }
    }
}
