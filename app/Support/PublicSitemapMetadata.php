<?php

namespace App\Support;

use DateTimeInterface;

final class PublicSitemapMetadata
{
    /**
     * The Laravel front controller may be reached via /public on shared
     * hosting. Use the configured public origin and root-relative routes,
     * never the request's rewritten base path.
     */
    public static function url(string $name, array $parameters = []): string
    {
        return rtrim((string) config('app.url'), '/').route($name, $parameters, false);
    }

    /**
     * Use actual page/template and public record modification timestamps.
     * Never stamp every sitemap response with the current request time.
     *
     * @param  array<int, string>  $files  Paths relative to the application root.
     * @param  iterable<mixed>  $dates
     */
    public static function lastModified(array $files = [], iterable $dates = []): ?string
    {
        $latest = 0;
        foreach (array_merge([
            'resources/views/components/layouts/public.blade.php',
            'config/agent.php',
        ], $files) as $file) {
            $path = base_path($file);
            if (is_file($path)) {
                $latest = max($latest, (int) filemtime($path));
            }
        }

        foreach ($dates as $date) {
            if ($date instanceof DateTimeInterface) {
                $latest = max($latest, $date->getTimestamp());
            } elseif (is_string($date) && $date !== '') {
                $timestamp = strtotime($date);
                if ($timestamp !== false) {
                    $latest = max($latest, $timestamp);
                }
            }
        }

        return $latest > 0 ? gmdate('Y-m-d\\TH:i:s\\Z', $latest) : null;
    }

    public static function entry(string $loc, ?string $lastmod, string $frequency, string $priority): string
    {
        $xml = '  <url>'."\n";
        $xml .= '    <loc>'.htmlspecialchars($loc, ENT_XML1, 'UTF-8').'</loc>'."\n";
        if ($lastmod !== null) {
            $xml .= '    <lastmod>'.htmlspecialchars($lastmod, ENT_XML1, 'UTF-8').'</lastmod>'."\n";
        }
        $xml .= '    <changefreq>'.$frequency.'</changefreq>'."\n";
        $xml .= '    <priority>'.$priority.'</priority>'."\n";

        return $xml.'  </url>'."\n";
    }
}
