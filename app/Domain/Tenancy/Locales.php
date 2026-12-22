<?php

namespace App\Domain\Tenancy;

/**
 * How a company sees numbers, money and dates. The language of the app stays
 * English; this only changes formats (1,234,567 vs 12,34,567 vs 1 234 567,
 * "Apr 1, 2027" vs "1 Apr 2027").
 */
final class Locales
{
    /** @var array<string, string> */
    private const LOCALES = [
        'en-US' => 'United States',
        'en-GB' => 'United Kingdom',
        'en-CA' => 'Canada (English)',
        'fr-CA' => 'Canada (French)',
        'en-AU' => 'Australia',
        'en-IN' => 'India',
    ];

    /** @var array<string, string> */
    private const COUNTRY_DEFAULTS = [
        'US' => 'en-US',
        'GB' => 'en-GB',
        'CA' => 'en-CA',
        'AU' => 'en-AU',
        'IN' => 'en-IN',
    ];

    public const FALLBACK = 'en-GB';

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(self::LOCALES);
    }

    /** @return list<array{code: string, name: string}> */
    public static function options(): array
    {
        $options = [];
        foreach (self::LOCALES as $code => $name) {
            $options[] = ['code' => $code, 'name' => $name];
        }

        return $options;
    }

    public static function defaultFor(?string $countryCode): string
    {
        return self::COUNTRY_DEFAULTS[strtoupper((string) $countryCode)] ?? self::FALLBACK;
    }
}
