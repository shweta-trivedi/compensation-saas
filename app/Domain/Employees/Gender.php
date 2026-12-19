<?php

namespace App\Domain\Employees;

/**
 * Sensitive: only shown to users with the `employees.view-sensitive` permission.
 * Stored to support pay-equity analysis.
 */
enum Gender: string
{
    case Female = 'female';
    case Male = 'male';
    case NonBinary = 'non_binary';
    case Undisclosed = 'undisclosed';

    public function label(): string
    {
        return match ($this) {
            self::Female => 'Female',
            self::Male => 'Male',
            self::NonBinary => 'Non-binary',
            self::Undisclosed => 'Prefers not to say',
        };
    }
}
