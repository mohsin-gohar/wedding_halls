<?php

namespace App\Services\Experimental;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/** Testing-only replacement for the public MCP search projection. */
final class D1PublicVenueSearch
{
    public function search(string $query, string $city): array
    {
        $origin = config('d1_qa.public_venues_origin');
        $key = config('d1_qa.public_venues_signing_key');
        if (! app()->environment('testing') || config('d1_qa.public_venues_enabled') !== true
            || config('app.timezone') !== 'UTC'
            || ! $this->simple($query, 100) || ! $this->simple($city, 80)
            || ! is_string($origin) || ! preg_match('#^http://127\.0\.0\.1:([1-9][0-9]{0,4})$#D', $origin, $match)
            || (int) $match[1] > 65535 || ! is_string($key) || ! preg_match('/^[a-fA-F0-9]{64}$/D', $key)) {
            throw new RuntimeException('Public venue QA unavailable.');
        }

        try {
            require_once base_path('experiments/cloudflare-d1/bridge-signer.php');
            $path = '/internal/v1/public-venues';
            $body = json_encode(['query' => $query, 'city' => $city], JSON_THROW_ON_ERROR);
            $headers = \RiwajD1BridgeSigner::sign($key, 'backend', $path, $body, time(), bin2hex(random_bytes(16)));
            $response = Http::withHeaders($headers)
                ->withOptions(['allow_redirects' => false, 'proxy' => ''])
                ->connectTimeout(1)->timeout(2)
                ->withBody($body, 'application/json')->post($origin.$path);
            $data = $response->status() === 200 && strlen($response->body()) <= 131072 ? $response->json() : null;
            if (! is_array($data) || count($data) !== 2 || ($data['code'] ?? null) !== 'ok' || ! is_array($data['data'] ?? null)) {
                throw new RuntimeException();
            }

            return $this->project($data['data'], $query, $city);
        } catch (Throwable) {
            // No fallback to a different data source or log containing response data.
            throw new RuntimeException('Public venue QA unavailable.');
        }
    }

    private function simple(mixed $value, int $max): bool
    {
        return is_string($value) && strlen($value) <= $max && trim($value) === $value
            && preg_match('/^[A-Za-z0-9 -]*$/D', $value);
    }

    private function nullableAscii(mixed $value, int $max): bool
    {
        return $value === null || (is_string($value) && strlen($value) <= $max && preg_match('/^[\x20-\x7e]*$/D', $value));
    }

    private function project(array $data, string $query, string $city): array
    {
        if (count($data) !== 2 || ! is_int($data['count'] ?? null) || ! is_array($data['venues'] ?? null)
            || ! array_is_list($data['venues']) || $data['count'] !== count($data['venues']) || $data['count'] > 10) {
            throw new RuntimeException();
        }
        $venues = [];
        $seen = [];
        $previous = null;
        foreach ($data['venues'] as $row) {
            if (! is_array($row) || count($row) !== 7
                || ! empty(array_diff(['name','slug','tagline','summary','city','minimumCapacity','maximumCapacity'], array_keys($row)))
                || ! $this->simple($row['name'], 255) || $row['name'] === ''
                || ! is_string($row['slug']) || strlen($row['slug']) > 255
                || ! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $row['slug'])
                || ! $this->nullableAscii($row['tagline'], 255) || ! $this->nullableAscii($row['summary'], 4096)
                || ! $this->nullableAscii($row['city'], 80)
                || ! is_int($row['minimumCapacity']) || ! is_int($row['maximumCapacity'])
                || $row['minimumCapacity'] < 0 || $row['maximumCapacity'] < $row['minimumCapacity']
                || isset($seen[$row['slug']])) {
                throw new RuntimeException();
            }
            $name = strtolower($row['name']);
            if (($previous !== null && strcmp($name, $previous) <= 0)
                || ($city !== '' && (! is_string($row['city']) || stripos($row['city'], $city) === false))
                || ($query !== '' && ! collect([$row['name'], $row['tagline'], $row['summary']])
                    ->contains(fn ($value) => is_string($value) && stripos($value, $query) !== false))) {
                throw new RuntimeException();
            }
            $previous = $name;
            $seen[$row['slug']] = true;
            // URLs are constructed by Laravel, never accepted from the provider.
            $venues[] = ['name' => $row['name'], 'url' => route('hall.showcase', $row['slug']),
                'tagline' => $row['tagline'], 'summary' => $row['summary'], 'city' => $row['city'],
                'minimumCapacity' => $row['minimumCapacity'], 'maximumCapacity' => $row['maximumCapacity']];
        }

        return ['count' => count($venues), 'venues' => $venues];
    }
}
