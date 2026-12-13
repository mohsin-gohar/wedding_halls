<?php

namespace App\Support;

/**
 * Request-independent localization defaults.
 *
 * Values come from config/localization.php so a deployment can serve a
 * country other than Pakistan without code changes. This helper deliberately
 * does not infer tax, legal or payment rules from a country.
 */
final class Localization
{
    public static function locale(): string
    {
        $locale = (string) app()->getLocale();

        return $locale !== '' ? $locale : (string) config('localization.default_locale', 'en');
    }

    public static function timezone(): string
    {
        return (string) config('app.timezone', 'UTC');
    }

    public static function country(): string
    {
        return strtoupper((string) config('localization.default_country', 'PK'));
    }

    /** @return array<string, mixed> */
    public static function countryProfile(?string $country = null): array
    {
        $code = strtoupper($country ?? self::country());
        $profile = config('localization.countries.'.$code, []);

        return is_array($profile) ? $profile : [];
    }

    public static function currency(?string $tenantCurrency = null): string
    {
        $candidate = strtoupper((string) ($tenantCurrency ?? ''));
        if ($candidate !== '' && self::supportsCurrency($candidate)) {
            return $candidate;
        }

        $countryCurrency = (string) (self::countryProfile()['currency'] ?? '');

        return $countryCurrency !== ''
            ? $countryCurrency
            : strtoupper((string) config('localization.default_currency', 'PKR'));
    }

    public static function supportsCurrency(string $currency): bool
    {
        return in_array(strtoupper($currency), (array) config('localization.supported_currencies', []), true);
    }

    public static function supportsLocale(string $locale): bool
    {
        return in_array($locale, (array) config('localization.supported_locales', []), true);
    }

    /**
     * Format an amount with its currency code. No currency-specific symbol or
     * decimal policy is invented; amounts are always shown with 2 decimals.
     */
    public static function formatMoney(float $amount, ?string $currency = null): string
    {
        return strtoupper($currency ?? self::currency()).' '.number_format($amount, 2, '.', ',');
    }

    /**
     * Every country code the platform is configured to operate in (data only;
     * calling this does not enable any country for billing or compliance).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function allCountries(): array
    {
        return (array) config('localization.countries', []);
    }

    /**
     * Country codes safe to offer in user-facing country selectors.
     *
     * @return array<int, string>
     */
    public static function supportedCountries(): array
    {
        return array_keys(self::allCountries());
    }

    /**
     * International dialling code for a country (e.g. '+44' for GB), or null
     * when the country has no configured profile.
     */
    public static function countryPhoneCode(?string $country = null): ?string
    {
        $profile = self::countryProfile($country);

        return $profile['phone_code'] ?? null;
    }

    /**
     * IANA timezone for a country's default profile (e.g. 'Europe/London' for
     * GB), or null when the country has no configured profile.
     */
    public static function countryTimezone(?string $country = null): ?string
    {
        $profile = self::countryProfile($country);

        return $profile['timezone'] ?? null;
    }

    /**
     * Default locale for a country's profile (e.g. 'en'), or null.
     */
    public static function countryLocale(?string $country = null): ?string
    {
        $profile = self::countryProfile($country);

        return $profile['locale'] ?? null;
    }

    /**
     * Format a phone number with its country dialling code. No validation is
     * performed here — validation rules live in the request/form layer.
     */
    public static function formatPhone(string $phone, ?string $country = null): string
    {
        $digits = preg_replace('/\D+/', '', $phone);
        $code = str_replace('+', '', self::countryPhoneCode($country) ?? '');

        if ($code !== '' && str_starts_with($digits, $code)) {
            return '+'.$code.' '.trim(substr($digits, strlen($code)));
        }

        return '+'.($code ?: '00').' '.$digits;
    }

    /**
     * Placeholder hint for a country's phone input (e.g. '+44 7xxx xxxxxx').
     */
    public static function phonePlaceholder(?string $country = null): string
    {
        $code = self::countryPhoneCode($country);

        return $code !== null ? $code.' [local number]' : '[international number]';
    }

    /**
     * Display name of a country, or the code itself when unknown.
     */
    public static function countryName(?string $country = null): string
    {
        $profile = self::countryProfile($country);

        return (string) ($profile['name'] ?? $country ?? '');
    }

    /**
     * Build a display address from optional parts, skipping blanks.
     */
    public static function formatAddress(?string $address = null, ?string $area = null, ?string $city = null, ?string $province = null, ?string $country = null): string
    {
        return collect([$address, $area, $city, $province, self::countryName($country)])
            ->filter(fn ($value) => is_string($value) && $value !== '')
            ->map(fn ($value) => trim((string) $value))
            ->unique()
            ->implode(', ');
    }
}
