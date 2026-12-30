<?php

namespace App\Support;

final class PublicContactNumber
{
    /**
     * Format click-to-chat numbers, without guessing an unknown country's
     * domestic number. Recognize Pakistan mobile numbers and explicit
     * international numbers; reject extensions and unusable input.
     */
    public static function whatsappDigits(?string $phone, ?string $country = null): ?string
    {
        $phone = trim((string) $phone);
        if ($phone === '' || ! preg_match('/^\+?[0-9\s().-]+$/D', $phone)) {
            return null;
        }

        $digits = preg_replace('/\D/', '', $phone);
        $country = strtoupper($country ?: (string) config('localization.default_country', 'PK'));

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        } elseif ($country === 'PK' && preg_match('/^03[0-9]{9}$/D', $digits)) {
            $digits = '92'.substr($digits, 1);
        } elseif (! str_starts_with($phone, '+')) {
            $prefix = ltrim((string) config("localization.countries.{$country}.phone_code", ''), '+');
            if ($prefix === '' || ! str_starts_with($digits, $prefix)) {
                return null;
            }
        }

        return preg_match('/^[1-9][0-9]{7,14}$/D', $digits) ? $digits : null;
    }
}
