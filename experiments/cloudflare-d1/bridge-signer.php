<?php

declare(strict_types=1);

/**
 * Local protocol signer only. Future Laravel service must produce the actor
 * and approved pricing from server-owned auth/permissions/business rules.
 * No HTTP client, no application configuration, no secret storage.
 */
final class RiwajD1BridgeSigner
{
    public static function sign(
        string $keyHex,
        string $keyId,
        string $path,
        string $body,
        int $timestamp,
        string $nonce
    ): array {
        $routes = [
            '/internal/v1/listing-inquiry' => 'backend',
            '/internal/v1/public-venues' => 'backend',
            '/internal/v1/session' => 'session',
            '/internal/v1/authorize-principal' => 'backend',
            '/internal/v1/reservations' => 'backend',
            '/internal/v1/cash-payments' => 'backend',
            '/internal/v1/expire-holds' => 'scheduler',
        ];
        if (($routes[$path] ?? null) !== $keyId || !preg_match('/^[a-fA-F0-9]{64}$/D', $keyHex)
            || !preg_match('/^[a-f0-9]{32}$/D', $nonce) || !preg_match('/^[0-9]{10}$/D', (string)$timestamp)
            || strlen($body) > 16384 || $body === '') {
            throw new InvalidArgumentException('Invalid D1 signing input.');
        }
        $canonical = implode("\n", ['riwaj-d1-v1','riwaj-d1-local-qa',$keyId,'POST',$path,(string)$timestamp,$nonce,hash('sha256',$body)]);
        return [
            'Content-Type' => 'application/json',
            'X-Riwaj-Key-Id' => $keyId,
            'X-Riwaj-Timestamp' => (string)$timestamp,
            'X-Riwaj-Nonce' => $nonce,
            'X-Riwaj-Signature' => hash_hmac('sha256', $canonical, hex2bin($keyHex)),
        ];
    }
}
