<?php

namespace App\Domain\Imports\Parsing;

use App\Domain\Employees\EmployeeStatus;
use App\Domain\Employees\EmploymentType;

/**
 * Maps free-text values like "Full Time", "FT", "Permanent", "Resigned" onto our fixed choices.
 */
final class ChoiceParser
{
    /** @var array<string, list<string>> */
    private const EMPLOYMENT_TYPES = [
        'full_time' => ['fulltime', 'ft', 'full', 'permanent', 'regular', 'fulltimeemployee', 'salaried'],
        'part_time' => ['parttime', 'pt', 'part', 'parttimeemployee', 'halftime'],
        'contract' => ['contract', 'contractor', 'contractual', 'temporary', 'temp', 'fixedterm', 'consultant', 'freelance', 'intern', 'internship'],
    ];

    /** @var array<string, list<string>> */
    private const STATUSES = [
        'active' => ['active', 'current', 'employed', 'working', 'onboarding', 'probation'],
        'on_leave' => ['onleave', 'leave', 'loa', 'leaveofabsence', 'maternityleave', 'paternityleave', 'sabbatical', 'inactive'],
        'terminated' => ['terminated', 'resigned', 'left', 'exited', 'inactiveterminated', 'separated', 'retired', 'former', 'dismissed', 'fired'],
    ];

    /**
     * @throws InvalidValue
     */
    public static function employmentType(string $value): EmploymentType
    {
        return EmploymentType::from(self::match($value, self::EMPLOYMENT_TYPES, 'employment type'));
    }

    /**
     * @throws InvalidValue
     */
    public static function status(string $value): EmployeeStatus
    {
        return EmployeeStatus::from(self::match($value, self::STATUSES, 'status'));
    }

    /**
     * @param  array<string, list<string>>  $choices
     */
    private static function match(string $value, array $choices, string $what): string
    {
        $key = (string) preg_replace('/[^a-z]/', '', mb_strtolower($value));

        foreach ($choices as $choice => $aliases) {
            if ($key === str_replace('_', '', $choice) || in_array($key, $aliases, true)) {
                return $choice;
            }
        }

        throw new InvalidValue("\"{$value}\" is not a known {$what}");
    }
}
