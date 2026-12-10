<?php

namespace App\Support;

/**
 * WCAG contrast helpers for theme and white-label accent colours.
 *
 * The house palette mixes very light gold (#C6A15B) with deep obsidian
 * (#171513). Light gold fails 4.5:1 text contrast on ivory surfaces and
 * becomes nearly invisible on dark surfaces, so every accent used as text
 * must be normalised before it reaches the browser.
 */
class AccessibleColor
{
    /**
     * Relative luminance of a #RRGGBB hex colour.
     */
    public static function luminance(string $hex): float
    {
        $hex = ltrim($hex, '#');

        if (strlen($hex) === 3) {
            $hex = implode('', array_map(
                fn (string $ch) => $ch.$ch,
                str_split($hex),
            ));
        }

        $r = hexdec($hex[0].$hex[1]) / 255;
        $g = hexdec($hex[2].$hex[3]) / 255;
        $b = hexdec($hex[4].$hex[5]) / 255;

        $linear = function (float $c): float {
            $c = $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;

            return $c;
        };

        $r = $linear($r);
        $g = $linear($g);
        $b = $linear($b);

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    /**
     * WCAG contrast ratio (1:1 – 21:1) between two hex colours.
     */
    public static function contrast(string $foregroundHex, string $backgroundHex): float
    {
        $l1 = self::luminance($foregroundHex);
        $l2 = self::luminance($backgroundHex);

        $lighter = max($l1, $l2);
        $darker = min($l1, $l2);

        return ($lighter + 0.05) / ($darker + 0.05);
    }

    /**
     * Blend a hex colour towards a target by the given amount (0 = original,
     * 1 = pure target). Used to darken or lighten accents safely.
     */
    public static function mix(string $hex, string $targetHex, float $amount): string
    {
        $from = self::rgb($hex);
        $to = self::rgb($targetHex);

        $mix = fn (int $a, int $b) => (int) round($a + ($b - $a) * $amount);

        return sprintf(
            '#%02x%02x%02x',
            $mix($from[0], $to[0]),
            $mix($from[1], $to[1]),
            $mix($from[2], $to[2]),
        );
    }

    /**
     * Return the darkest accessible variant of `$hex` that reaches at least
     * `$minimum` contrast against a light background (e.g. ivory surfaces).
     */
    public static function onLight(string $hex, string $background, float $minimum = 4.5): string
    {
        $original = self::normalize($hex);
        $target = '#171513';

        if (self::contrast($original, $background) >= $minimum) {
            return $original;
        }

        for ($i = 1; $i <= 12; $i++) {
            $mix = 0.92 - ($i * 0.02); // 0.90 … 0.76 towards obsidian (darker)
            $candidate = self::mix($original, $target, $mix);

            if (self::contrast($candidate, $background) >= $minimum) {
                return $candidate;
            }
        }

        return $target;
    }

    /**
     * Return the lightest accessible variant of `$hex` that reaches at least
     * `$minimum` contrast against a dark background (e.g. obsidian surfaces).
     */
    public static function onDark(string $hex, string $background, float $minimum = 4.5): string
    {
        $original = self::normalize($hex);
        $target = '#F8F5EF';

        if (self::contrast($original, $background) >= $minimum) {
            return $original;
        }

        for ($i = 1; $i <= 12; $i++) {
            $mix = 0.08 + ($i * 0.06); // towards ivory
            $candidate = self::mix($original, $target, $mix);

            if (self::contrast($candidate, $background) >= $minimum) {
                return $candidate;
            }
        }

        return $target;
    }

    private static function normalize(string $hex): string
    {
        $hex = ltrim($hex, '#');

        if (strlen($hex) === 3) {
            $hex = implode('', array_map(fn (string $ch) => $ch.$ch, str_split($hex)));
        }

        return '#'.strtoupper(substr($hex, 0, 6));
    }

    private static function rgb(string $hex): array
    {
        $hex = self::normalize($hex);
        $hex = substr($hex, 1);

        return [
            hexdec($hex[0].$hex[1]),
            hexdec($hex[2].$hex[3]),
            hexdec($hex[4].$hex[5]),
        ];
    }
}
