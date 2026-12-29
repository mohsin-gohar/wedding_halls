<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Throwable;

final class PrivateClamAvHttpsScanner
{
    private const MAX_BYTES = 25165824;

    private const RESPONSE_LIMIT = 1024;

    public static function configured(): bool
    {
        $url = config('services.clamav.https_url');
        $token = config('services.clamav.https_token');

        if (! is_string($url) || ! is_string($token)
            || filter_var($url, FILTER_VALIDATE_URL) === false
            || preg_match('/^[A-Za-z0-9_-]{43,128}$/D', $token) !== 1) {
            return false;
        }

        $parts = parse_url($url);

        return is_array($parts)
            && ($parts['scheme'] ?? null) === 'https'
            && ! empty($parts['host'])
            && ($parts['path'] ?? null) === '/scan'
            && ! isset($parts['user'])
            && ! isset($parts['pass'])
            && ! isset($parts['query'])
            && ! isset($parts['fragment']);
    }

    /** @return array{status: string, message?: string, virus?: string} */
    public function scan(string $filePath): array
    {
        if (! self::configured()) {
            return $this->error();
        }

        $limit = min(self::MAX_BYTES, (int) config('services.clamav.max_file_size', self::MAX_BYTES));
        if ($limit < 1) {
            return $this->error();
        }

        // Read exactly the bytes sent, bounded even if file size changes.
        $content = @file_get_contents($filePath, false, null, 0, $limit + 1);
        if ($content === false || $content === '' || strlen($content) > $limit) {
            return $this->error();
        }

        $digest = hash('sha256', $content);

        try {
            $response = Http::withToken(config('services.clamav.https_token'))
                ->acceptJson()
                ->connectTimeout(3)
                ->timeout(25)
                ->withoutRedirecting()
                ->withOptions([
                    'verify' => true,
                    'stream' => true,
                    'read_timeout' => 3.0,
                    'decode_content' => false,
                ])
                ->withHeaders(['Accept-Encoding' => 'identity'])
                ->withBody($content, 'application/octet-stream')
                ->post(config('services.clamav.https_url'));

            try {
                if ($response->status() !== 200
                    || strtolower(trim(explode(';', $response->header('Content-Type'), 2)[0])) !== 'application/json'
                    || ! in_array(strtolower($response->header('Content-Encoding')), ['', 'identity'], true)) {
                    return $this->error();
                }

                $stream = $response->toPsrResponse()->getBody();
                $body = '';
                $deadline = microtime(true) + 4;
                while (! $stream->eof() && strlen($body) <= self::RESPONSE_LIMIT) {
                    if (microtime(true) >= $deadline) {
                        return $this->error();
                    }

                    $chunk = $stream->read(self::RESPONSE_LIMIT + 1 - strlen($body));
                    if ($chunk === '') {
                        return $this->error();
                    }

                    $body .= $chunk;
                }

                if (strlen($body) > self::RESPONSE_LIMIT || ! $stream->eof()) {
                    return $this->error();
                }

                $verdict = json_decode($body, true, 8, JSON_THROW_ON_ERROR);
                if (! is_array($verdict) || count($verdict) !== 2
                    || ! is_string($verdict['sha256'] ?? null)
                    || ! hash_equals($digest, $verdict['sha256'])) {
                    return $this->error();
                }

                // Never propagate remote free-form strings into user messages or logs.
                return match ($verdict['status'] ?? null) {
                    'CLEAN' => ['status' => 'CLEAN'],
                    'INFECTED' => ['status' => 'INFECTED', 'virus' => 'Private-ClamAV-Detection'],
                    'SCAN_INCOMPLETE' => ['status' => 'INFECTED', 'virus' => 'Heuristics.Limits.Exceeded'],
                    default => $this->error(),
                };
            } finally {
                $response->close();
            }
        } catch (Throwable) {
            // Exceptions may contain endpoint, request details or response data.
            // Never include any of those in our result.
            return $this->error();
        }
    }

    private function error(): array
    {
        return ['status' => 'ERROR', 'message' => 'Private HTTPS malware scanner did not return a verified verdict.'];
    }
}
