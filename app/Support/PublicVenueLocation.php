<?php

namespace App\Support;

use App\Models\Venue;

/**
 * The public hall location is limited to information entered for the venue.
 * A locality is not a street address or a destination pin.
 */
final class PublicVenueLocation
{
    /** @return array{city: ?string, summary: string, address: array, map_url: ?string, embed_url: ?string, latitude: ?string, longitude: ?string} */
    public static function details(?Venue $venue, ?string $country): array
    {
        $city = self::clean($venue?->city);
        $area = self::clean($venue?->area);
        $country = strtoupper(trim((string) $country));
        $country = in_array($country, Localization::supportedCountries(), true) ? $country : null;
        $countryName = $country !== null ? Localization::countryName($country) : null;

        // Also recognize the legacy registration initializer when an older
        // tenant has no country set. Recognition does not publish a country.
        $localities = array_filter([$city, $area, $country, $countryName]);
        foreach (Localization::allCountries() as $code => $profile) {
            $localities[] = $code;
            $localities[] = $profile['name'] ?? $code;
        }

        $street = self::clean($venue?->address);
        if ($street !== null && self::onlyLocality($street, $localities)) {
            $street = null;
        }

        $postal = array_filter([
            'streetAddress' => $street,
            'addressLocality' => $city,
            'addressCountry' => $country,
        ], static fn ($value) => $value !== null);
        $address = $postal === [] ? [] : ['@type' => 'PostalAddress'] + $postal;

        $parts = [];
        foreach ([$street, $area, $city, $countryName] as $part) {
            if ($part !== null && ! str_contains(' '.self::normalized(implode(' ', $parts)).' ', ' '.self::normalized($part).' ')) {
                $parts[] = $part;
            }
        }
        $summary = implode(', ', $parts);

        $latitude = self::coordinate($venue?->latitude, 90);
        $longitude = self::coordinate($venue?->longitude, 180);
        if ($latitude === null || $longitude === null || ((float) $latitude === 0.0 && (float) $longitude === 0.0)) {
            $latitude = $longitude = null;
        }

        $map = self::safeGoogleMapsUrl($venue?->google_maps_url);
        if ($map !== null && self::mapContainsOnlyLocality($map, $localities)) {
            $map = null;
        }
        $embed = self::embeddable($map) ? $map : null;

        // A direct, owner-entered Google Maps link is kept even if Google
        // does not support embedding that form. Embed only known safe paths.
        if ($latitude !== null && $longitude !== null) {
            $query = $latitude.','.$longitude;
        } else {
            $query = $street !== null ? $summary : null;
        }
        if ($query !== null) {
            $map ??= 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($query);
            $embed ??= 'https://www.google.com/maps?q='.rawurlencode($query).'&output=embed';
        }

        return [
            'city' => $city,
            'summary' => $summary,
            'address' => $address,
            'map_url' => $map,
            'embed_url' => $embed,
            'latitude' => $latitude,
            'longitude' => $longitude,
        ];
    }

    /**
     * Allow location-bearing HTTPS Google Maps paths only. Arbitrary URLs
     * cannot become public links or embedded third-party content.
     */
    public static function safeGoogleMapsUrl(?string $value): ?string
    {
        $url = self::clean($value);
        if ($url === null || strlen($url) > 500 || ! filter_var($url, FILTER_VALIDATE_URL)
            || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
            return null;
        }

        $parts = parse_url($url);
        if (! is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https'
            || isset($parts['user']) || isset($parts['pass']) || (isset($parts['port']) && $parts['port'] !== 443)) {
            return null;
        }

        $host = strtolower($parts['host'] ?? '');
        $path = $parts['path'] ?? '/';
        if ($host === 'maps.app.goo.gl') {
            return preg_match('~^/[A-Za-z0-9_-]+/?$~D', $path) ? $url : null;
        }
        if ($host === 'goo.gl') {
            return preg_match('~^/maps/[A-Za-z0-9_-]+/?$~D', $path) ? $url : null;
        }
        if (! in_array($host, ['www.google.com', 'google.com', 'maps.google.com'], true)) {
            return null;
        }

        parse_str($parts['query'] ?? '', $query);
        $hasQuery = static fn ($key) => isset($query[$key]) && is_string($query[$key]) && trim($query[$key]) !== '';
        if (in_array($path, ['/maps', '/maps/', '/maps/search', '/maps/search/', '/maps/dir', '/maps/dir/'], true)
            || ($host === 'maps.google.com' && $path === '/')) {
            return $hasQuery('q') || $hasQuery('query') || $hasQuery('destination') ? $url : null;
        }
        if (in_array($path, ['/maps/embed', '/maps/embed/'], true)) {
            return $hasQuery('pb') || $hasQuery('q') ? $url : null;
        }

        if (preg_match('~^/maps/(?:place|search|dir)/[^/]+(?:/[^/]+)*/?$~D', $path)
            || preg_match('~^/maps/@-?\d+(?:\.\d+)?,-?\d+(?:\.\d+)?(?:,|/|$)~', $path)) {
            return $url;
        }

        return null;
    }

    private static function embeddable(?string $url): bool
    {
        if ($url === null) {
            return false;
        }
        $parts = parse_url($url);
        if (! in_array(strtolower($parts['host'] ?? ''), ['www.google.com', 'google.com', 'maps.google.com'], true)) {
            return false;
        }

        if (in_array($parts['path'] ?? '', ['/maps/embed', '/maps/embed/'], true)) {
            return true;
        }
        parse_str($parts['query'] ?? '', $query);

        return ($query['output'] ?? null) === 'embed' && ($parts['path'] ?? '') === '/maps';
    }

    private static function mapContainsOnlyLocality(string $url, array $localities): bool
    {
        $parts = parse_url($url);
        parse_str($parts['query'] ?? '', $query);
        foreach (['q', 'query', 'destination'] as $key) {
            if (is_string($query[$key] ?? null) && self::onlyLocality($query[$key], $localities)) {
                return true;
            }
        }
        if (preg_match('~^/maps/(?:place|search)/([^/]+)~', $parts['path'] ?? '', $match)) {
            return self::onlyLocality(urldecode($match[1]), $localities);
        }

        return false;
    }

    private static function coordinate(mixed $value, int $limit): ?string
    {
        if (! is_numeric($value) || ! is_finite((float) $value) || abs((float) $value) > $limit) {
            return null;
        }

        return (string) $value;
    }

    private static function clean(?string $value): ?string
    {
        $value = trim((string) $value);

        return in_array(self::normalized($value), ['', 'n a', 'unknown', 'not provided', 'not specified', 'not available', 'none', 'tbc', 'to be confirmed'], true)
            ? null : $value;
    }

    private static function normalized(string $value): string
    {
        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($value)) ?? '');
    }

    private static function onlyLocality(string $value, array $localities): bool
    {
        $value = self::normalized($value);
        if ($value === '') {
            return true;
        }
        $labels = array_unique(array_filter(array_map(self::normalized(...), $localities)));
        usort($labels, static fn ($a, $b) => strlen($b) <=> strlen($a));

        // Every whole word must be accounted for by actual locality labels;
        // street numbers or extra street words prevent this match.
        while ($value !== '') {
            foreach ($labels as $label) {
                if ($value === $label || str_starts_with($value, $label.' ')) {
                    $value = trim(substr($value, strlen($label)));

                    continue 2;
                }
            }

            return false;
        }

        return true;
    }
}
