<?php

namespace App\Domain\Imports\Parsing;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Turns salary text into an exact decimal string with 2 places, never a float.
 *
 *   "85000"          -> "85000.00"
 *   "1,20,000.50"    -> "120000.50"   (Indian grouping)
 *   "€85.000,00"     -> "85000.00"    (European)
 *   "$95k"           -> "95000.00"
 *   "USD 72,500"     -> "72500.00"
 */
final class MoneyParser
{
    /**
     * @throws InvalidValue
     */
    public static function parse(string $value): string
    {
        $original = $value;
        $value = trim($value);

        $multiplier = 1;
        if (preg_match('/^(.*?)\s*([kKmM])$/u', $value, $m)) {
            $multiplier = strtolower($m[2]) === 'k' ? 1000 : 1_000_000;
            $value = $m[1];
        }

        // Drop currency symbols/codes and spaces (incl. non-breaking), keep digits , . and minus
        $value = (string) preg_replace('/[^\d,.\-]/u', '', $value);

        if ($value === '' || ! preg_match('/\d/', $value)) {
            throw new InvalidValue("\"{$original}\" is not a number");
        }

        $value = self::normalizeSeparators($value, $original);

        if (! preg_match('/^-?\d+(\.\d+)?$/', $value)) {
            throw new InvalidValue("\"{$original}\" is not a number");
        }

        return (string) BigDecimal::of($value)
            ->multipliedBy($multiplier)
            ->toScale(2, RoundingMode::HalfUp);
    }

    private static function normalizeSeparators(string $value, string $original): string
    {
        $hasComma = str_contains($value, ',');
        $hasDot = str_contains($value, '.');

        if ($hasComma && $hasDot) {
            // Whichever comes last is the decimal separator.
            return strrpos($value, ',') > strrpos($value, '.')
                ? str_replace(['.', ','], ['', '.'], $value)   // 85.000,50
                : str_replace(',', '', $value);                 // 1,20,000.50 / 85,000.50
        }

        if ($hasComma) {
            // 85,000 / 1,20,000 -> thousands; 85000,5 or 85000,50 -> decimal
            if (preg_match('/^-?\d{1,3}(,\d{2,3})*,\d{3}$/', $value)) {
                return str_replace(',', '', $value);
            }
            if (preg_match('/^-?\d+,\d{1,2}$/', $value)) {
                return str_replace(',', '.', $value);
            }

            throw new InvalidValue("\"{$original}\" has an unclear number format");
        }

        if ($hasDot && preg_match('/^-?\d{1,3}(\.\d{3})+$/', $value) && substr_count($value, '.') > 1) {
            return str_replace('.', '', $value); // 1.250.000 (European thousands)
        }

        if ($hasDot && preg_match('/^-?\d{1,3}\.\d{3}$/', $value) && (int) explode('.', ltrim($value, '-'))[0] >= 10) {
            return str_replace('.', '', $value); // 85.000 -> 85000 (a salary of 85.000 is implausible)
        }

        return $value;
    }
}
