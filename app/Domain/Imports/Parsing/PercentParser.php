<?php

namespace App\Domain\Imports\Parsing;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;

/**
 * Parses "10", "10%", "12.5 %" into a percentage with 2 decimals ("10.00").
 */
final class PercentParser
{
    /**
     * @throws InvalidValue
     */
    public static function parse(string $value, int $max = 500): string
    {
        $clean = str_replace([' ', '%', "\u{A0}"], '', trim($value));
        $clean = str_replace(',', '.', $clean);

        try {
            $number = BigDecimal::of($clean)->toScale(2, RoundingMode::HalfUp);
        } catch (MathException) {
            throw new InvalidValue("\"{$value}\" is not a percentage");
        }

        if ($number->isNegative() || $number->isGreaterThan($max)) {
            throw new InvalidValue("\"{$value}\" must be between 0 and {$max}%");
        }

        return (string) $number;
    }
}
