<?php

namespace App\Domain\Compensation\Cycles;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * Share of the review period an employee was in the company:
 *   days from max(hire date, start) to the effective date ÷ days from start to the effective date,
 * between 0 and 1, 4 decimals.
 */
final class Proration
{
    public static function factor(?CarbonImmutable $hireDate, CarbonImmutable $start, CarbonImmutable $effective): string
    {
        $period = (int) $start->diffInDays($effective);
        if ($hireDate === null || $period <= 0 || $hireDate->lessThanOrEqualTo($start)) {
            return '1.0000';
        }

        if ($hireDate->greaterThanOrEqualTo($effective)) {
            return '0.0000';
        }

        $served = (int) $hireDate->diffInDays($effective);

        return (string) BigDecimal::of($served)->dividedBy($period, 4, RoundingMode::HalfUp);
    }
}
