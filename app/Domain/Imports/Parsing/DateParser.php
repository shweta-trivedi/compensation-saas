<?php

namespace App\Domain\Imports\Parsing;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * Turns the many date formats found in HR spreadsheets into a date.
 *
 * Always accepted: 2024-03-15, 15-Mar-2024, March 15 2024, Excel serial numbers (45366).
 * Numeric dates like 03/04/2024 are ambiguous, so the import chooses an order once per file.
 */
final class DateParser
{
    public const DMY = 'dmy';

    public const MDY = 'mdy';

    public const YMD = 'ymd';

    /**
     * @return array<string, string>
     */
    public static function orders(): array
    {
        return [
            self::DMY => 'Day/Month/Year (15/03/2024)',
            self::MDY => 'Month/Day/Year (03/15/2024)',
            self::YMD => 'Year/Month/Day (2024/03/15)',
        ];
    }

    /**
     * @throws InvalidValue when the value is not a valid date
     */
    public static function parse(string $value, string $order): CarbonImmutable
    {
        $value = trim($value);

        // ISO: 2024-03-15 (optionally with a time part from Excel exports)
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})(?:[ T].*)?$/', $value, $m)) {
            return self::make((int) $m[1], (int) $m[2], (int) $m[3], $value);
        }

        // Excel serial date number, e.g. 45366 = 2024-03-15
        if (preg_match('/^\d{5}(\.0+)?$/', $value) && (int) $value > 20000 && (int) $value < 80000) {
            return CarbonImmutable::create(1899, 12, 30)->addDays((int) $value)->startOfDay();
        }

        // Numeric with separators: 15/03/2024, 03.15.24, 2024/3/15
        if (preg_match('/^(\d{1,4})[\/.\-](\d{1,2})[\/.\-](\d{1,4})$/', $value, $m)) {
            [$a, $b, $c] = [(int) $m[1], (int) $m[2], (int) $m[3]];

            if (strlen($m[1]) === 4) {
                return self::make($a, $b, $c, $value);
            }

            $year = $c < 100 ? 2000 + $c - ($c > 50 ? 100 : 0) : $c;

            return match ($order) {
                self::MDY => self::make($year, $a, $b, $value),
                default => self::make($year, $b, $a, $value),
            };
        }

        // Month names: 15-Mar-2024, 15 March 2024, Mar 15, 2024
        if (preg_match('/[a-z]/i', $value)) {
            try {
                return CarbonImmutable::parse($value)->startOfDay();
            } catch (Throwable) {
                // fall through
            }
        }

        throw new InvalidValue("\"{$value}\" is not a recognised date");
    }

    private static function make(int $year, int $month, int $day, string $original): CarbonImmutable
    {
        if (! checkdate($month, $day, $year) || $year < 1900 || $year > 2100) {
            throw new InvalidValue("\"{$original}\" is not a valid date");
        }

        return CarbonImmutable::create($year, $month, $day)->startOfDay();
    }
}
