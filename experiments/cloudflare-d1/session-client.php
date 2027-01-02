<?php
declare(strict_types=1);

require_once __DIR__.'/bridge-signer.php';

/**
 * QA-only persistence adapter for opaque authenticated server session state.
 * Not wired into Laravel's SessionHandlerInterface: caller must coordinate
 * request locks, regenerate/invalidate, and version conflicts explicitly.
 * All keys must be independent, supplied at runtime. Never log the arguments.
 */
final class RiwajD1SessionClient
{
    public function __construct(
        private readonly bool $localQaEnabled,
        private readonly Closure $transport,
        private readonly string $signingHex,
        private readonly string $indexHex,
        private readonly string $encryptionHex
    ) {
        $keys = array_map('strtolower', [$signingHex, $indexHex, $encryptionHex]);
        if (count(array_unique($keys)) !== 3 || count(array_filter($keys, fn($k) => preg_match('/^[a-f0-9]{64}$/D', $k))) !== 3) {
            throw new InvalidArgumentException('Independent session keys required.');
        }
    }

    private function opaque(string $id): string
    {
        // Laravel's generated 40-character alphanumeric session ID.
        if (!preg_match('/^[a-zA-Z0-9]{40}$/D', $id)) throw new RuntimeException('Invalid session identifier.');
        return hash_hmac('sha256', 'riwaj-session-id-v1:'.$id, hex2bin($this->indexHex));
    }

    private function ciphertext(string $id, int $version, string $payload): string
    {
        if (strlen($payload) > 8000) throw new RuntimeException('Session payload limit exceeded.');
        $iv = random_bytes(12);
        $encrypted = openssl_encrypt($payload, 'aes-256-gcm', hex2bin($this->encryptionHex),
            OPENSSL_RAW_DATA, $iv, $tag, 'riwaj-session-v1:'.$id.':'.$version, 16);
        if ($encrypted === false || strlen($tag) !== 16) throw new RuntimeException('Session encryption failed.');
        return base64_encode($iv.$encrypted.$tag);
    }

    private function call(array $command): array
    {
        if (!$this->localQaEnabled) throw new RuntimeException('Session adapter disabled.');
        try {
            $path = '/internal/v1/session';
            $body = json_encode($command, JSON_THROW_ON_ERROR);
            $headers = RiwajD1BridgeSigner::sign($this->signingHex, 'session', $path, $body, time(), bin2hex(random_bytes(16)));
            $r = ($this->transport)($path, $headers, $body);
            if (!is_array($r) || ($r['status'] ?? null) !== 200 || !is_string($r['body'] ?? null) || strlen($r['body']) > 16384) throw new RuntimeException();
            $json = json_decode($r['body'], true, 16, JSON_THROW_ON_ERROR);
            if (!is_array($json) || count($json) !== 2 || ($json['code'] ?? null) !== 'ok' || !is_array($json['data'] ?? null)) throw new RuntimeException();
            return $json['data'];
        } catch (Throwable) {
            // An unknown write result or failed read is not an empty session.
            throw new RuntimeException('Session provider unavailable or outcome unconfirmed.');
        }
    }

    private function decision(array $result, ?int $version): bool
    {
        if ($result === ['applied'=>false]) return false;
        if ($result === ($version === null ? ['applied'=>true] : ['applied'=>true,'version'=>$version])) return true;
        throw new RuntimeException('Invalid session provider decision.');
    }

    public function create(string $id, string $payload): bool
    {
        $key = $this->opaque($id);
        return $this->decision($this->call(['op'=>'create','id'=>$key,'ciphertext'=>$this->ciphertext($key,1,$payload)]),1);
    }

    public function read(string $id): ?array
    {
        $key = $this->opaque($id);
        $r = $this->call(['op'=>'read','id'=>$key]);
        if ($r === ['found'=>false]) return null;
        if (count($r) !== 4 || ($r['found'] ?? null) !== true || !is_int($r['version'] ?? null)
            || $r['version'] < 1 || $r['version'] > 1000000000 || !is_int($r['expiresAt'] ?? null)
            || $r['expiresAt'] <= time() || !is_string($r['ciphertext'] ?? null)) throw new RuntimeException('Invalid session provider result.');
        $bytes = base64_decode($r['ciphertext'], true);
        if ($bytes === false || strlen($bytes) < 28 || strlen($bytes) > 8028 || base64_encode($bytes) !== $r['ciphertext']) throw new RuntimeException('Invalid encrypted session.');
        $plain = openssl_decrypt(substr($bytes,12,-16),'aes-256-gcm',hex2bin($this->encryptionHex),OPENSSL_RAW_DATA,
            substr($bytes,0,12),substr($bytes,-16),'riwaj-session-v1:'.$key.':'.$r['version']);
        if ($plain === false) throw new RuntimeException('Session authentication failed.');
        return ['payload'=>$plain,'version'=>$r['version']];
    }

    public function write(string $id, int $version, string $payload): bool
    {
        if ($version < 1 || $version >= 1000000000) throw new RuntimeException('Invalid session version.');
        $key = $this->opaque($id);
        return $this->decision($this->call(['op'=>'write','id'=>$key,'version'=>$version,'ciphertext'=>$this->ciphertext($key,$version+1,$payload)]),$version+1);
    }

    public function rotate(string $oldId, int $version, string $newId, string $payload): bool
    {
        if ($version < 1 || $version >= 1000000000 || $oldId === $newId) throw new RuntimeException('Invalid session rotation.');
        $old = $this->opaque($oldId); $new = $this->opaque($newId);
        return $this->decision($this->call(['op'=>'rotate','id'=>$old,'version'=>$version,'newId'=>$new,'ciphertext'=>$this->ciphertext($new,1,$payload)]),1);
    }

    public function revoke(string $id): bool
    {
        return $this->decision($this->call(['op'=>'revoke','id'=>$this->opaque($id)]),null);
    }
}
