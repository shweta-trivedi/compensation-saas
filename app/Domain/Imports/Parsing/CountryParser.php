<?php

namespace App\Domain\Imports\Parsing;

use App\Domain\Tenancy\Countries;

/**
 * Turns "IN", "India", "USA" or "United Kingdom" into an ISO 3166 two-letter code.
 */
final class CountryParser
{
    /** Common spellings that are not the official name. */
    private const ALIASES = [
        'usa' => 'US', 'unitedstatesofamerica' => 'US', 'america' => 'US',
        'uk' => 'GB', 'gbr' => 'GB', 'greatbritain' => 'GB', 'england' => 'GB', 'scotland' => 'GB', 'wales' => 'GB',
        'ind' => 'IN', 'bharat' => 'IN',
        'uae' => 'AE', 'are' => 'AE', 'emirates' => 'AE',
        'sgp' => 'SG', 'aus' => 'AU', 'can' => 'CA', 'deu' => 'DE', 'fra' => 'FR', 'nld' => 'NL', 'irl' => 'IE',
        'holland' => 'NL', 'turkiye' => 'TR', 'turkey' => 'TR', 'ksa' => 'SA',
    ];

    /**
     * @throws InvalidValue
     */
    public static function parse(string $value): string
    {
        $trimmed = trim($value);
        $key = (string) preg_replace('/[^a-z]/', '', mb_strtolower($trimmed));

        if (preg_match('/^[A-Za-z]{2}$/', $trimmed)) {
            return strtoupper($trimmed) === 'UK' ? 'GB' : strtoupper($trimmed);
        }

        if (isset(self::ALIASES[$key])) {
            return self::ALIASES[$key];
        }

        foreach (Countries::all() as $code => $country) {
            if ((string) preg_replace('/[^a-z]/', '', mb_strtolower($country['name'])) === $key) {
                return $code;
            }
        }

        throw new InvalidValue("\"{$value}\" is not a country we recognise; use the 2-letter code, e.g. IN or US");
    }
}
