<?php

namespace App\Domain\Tenancy;

/**
 * Typed access to config/countries.php.
 */
final class Countries
{
    /**
     * @return array<string, array{name: string, currency: string, timezone: string}>
     */
    public static function all(): array
    {
        /** @var array<string, array{name: string, currency: string, timezone: string}> $countries */
        $countries = config('countries', []);

        return $countries;
    }

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_keys(self::all());
    }

    /**
     * Distinct currency codes used by the supported countries, sorted.
     *
     * @return list<string>
     */
    public static function currencies(): array
    {
        $currencies = array_values(array_unique(array_column(self::all(), 'currency')));
        sort($currencies);

        return $currencies;
    }

    /**
     * Options for the sign-up / company forms.
     *
     * @return list<array{code: string, name: string, currency: string, timezone: string}>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::all() as $code => $country) {
            $options[] = ['code' => $code, ...$country];
        }

        return $options;
    }
}
