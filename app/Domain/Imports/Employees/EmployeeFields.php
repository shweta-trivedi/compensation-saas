<?php

namespace App\Domain\Imports\Employees;

/**
 * The fields an employee import understands, with the column headers we recognise
 * automatically. Header matching ignores case, spaces and punctuation.
 */
final class EmployeeFields
{
    /**
     * @return array<string, array{label: string, required: bool, help: string, aliases: list<string>}>
     */
    public static function all(): array
    {
        return [
            'employee_code' => [
                'label' => 'Employee ID', 'required' => true,
                'help' => 'The ID from your HR system. Used to match employees on re-import.',
                'aliases' => ['employee id', 'emp id', 'employee number', 'emp no', 'employee no', 'employee code', 'emp code', 'staff id', 'staff number', 'worker id', 'personnel number', 'id'],
            ],
            'first_name' => [
                'label' => 'First name', 'required' => false,
                'help' => 'Required unless "Full name" is mapped.',
                'aliases' => ['first name', 'firstname', 'given name', 'forename', 'first'],
            ],
            'last_name' => [
                'label' => 'Last name', 'required' => false,
                'help' => 'Required unless "Full name" is mapped.',
                'aliases' => ['last name', 'lastname', 'surname', 'family name', 'last'],
            ],
            'full_name' => [
                'label' => 'Full name', 'required' => false,
                'help' => 'Use when first and last names are in one column; split at the last space.',
                'aliases' => ['full name', 'name', 'employee name', 'emp name', 'display name'],
            ],
            'email' => [
                'label' => 'Email', 'required' => false, 'help' => '',
                'aliases' => ['email', 'e-mail', 'work email', 'email address', 'official email', 'company email'],
            ],
            'job_title' => [
                'label' => 'Job title', 'required' => false, 'help' => '',
                'aliases' => ['job title', 'title', 'designation', 'position', 'role', 'position title'],
            ],
            'department' => [
                'label' => 'Department', 'required' => false, 'help' => 'Matched by name.',
                'aliases' => ['department', 'dept', 'department name', 'team', 'division'],
            ],
            'location' => [
                'label' => 'Location', 'required' => false, 'help' => 'Matched by name.',
                'aliases' => ['location', 'office', 'work location', 'site', 'city', 'base location'],
            ],
            'job_family' => [
                'label' => 'Job family', 'required' => false, 'help' => 'Matched by name.',
                'aliases' => ['job family', 'family', 'function', 'job function'],
            ],
            'job_level' => [
                'label' => 'Job level', 'required' => false, 'help' => 'Matched by code, e.g. L3.',
                'aliases' => ['job level', 'level', 'grade', 'band', 'job grade', 'pay grade'],
            ],
            'manager_code' => [
                'label' => 'Manager Employee ID', 'required' => false,
                'help' => "The manager's Employee ID (in this file or already imported).",
                'aliases' => ['manager id', 'manager employee id', 'manager emp id', 'reports to', 'reporting manager id', 'supervisor id', 'line manager id', 'manager code', 'manager'],
            ],
            'employment_type' => [
                'label' => 'Employment type', 'required' => false, 'help' => 'Full-time, part-time or contract.',
                'aliases' => ['employment type', 'employee type', 'worker type', 'contract type', 'type'],
            ],
            'status' => [
                'label' => 'Status', 'required' => false, 'help' => 'Active, on leave or terminated.',
                'aliases' => ['status', 'employment status', 'employee status'],
            ],
            'hire_date' => [
                'label' => 'Hire date', 'required' => true, 'help' => '',
                'aliases' => ['hire date', 'date of joining', 'doj', 'joining date', 'start date', 'date hired', 'join date', 'original hire date'],
            ],
            'termination_date' => [
                'label' => 'Termination date', 'required' => false, 'help' => '',
                'aliases' => ['termination date', 'leaving date', 'exit date', 'end date', 'last working day', 'date of leaving', 'dol'],
            ],
            'base_salary' => [
                'label' => 'Base salary (annual)', 'required' => false,
                'help' => 'Annual amount, e.g. 85000, 1,20,000.50, €85.000,00 or 95k.',
                'aliases' => ['base salary', 'salary', 'annual salary', 'base pay', 'annual base', 'ctc', 'fixed pay', 'basic salary', 'current salary', 'annual base salary'],
            ],
            'currency' => [
                'label' => 'Currency', 'required' => false, 'help' => 'ISO code, e.g. USD. Defaults to the location or company currency.',
                'aliases' => ['currency', 'salary currency', 'pay currency', 'ccy'],
            ],
            'salary_effective_date' => [
                'label' => 'Salary effective date', 'required' => false, 'help' => 'Defaults to the date chosen for this import.',
                'aliases' => ['salary effective date', 'effective date', 'salary date', 'effective from'],
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    public static function label(string $key): string
    {
        return self::all()[$key]['label'] ?? $key;
    }

    /**
     * Guess which file column belongs to which field.
     *
     * @param  list<string>  $headers
     * @return array<string, string|null> field key => header (or null)
     */
    public static function autoMap(array $headers): array
    {
        $byNormalized = [];
        foreach ($headers as $header) {
            $byNormalized[self::normalizeHeader($header)] ??= $header;
        }

        $mapping = [];
        $used = [];

        foreach (self::all() as $key => $field) {
            $mapping[$key] = null;

            foreach ([$field['label'], ...$field['aliases']] as $alias) {
                $header = $byNormalized[self::normalizeHeader($alias)] ?? null;

                if ($header !== null && ! isset($used[$header])) {
                    $mapping[$key] = $header;
                    $used[$header] = true;
                    break;
                }
            }
        }

        // A single "Name" column means full name, not first/last.
        if ($mapping['first_name'] !== null && $mapping['last_name'] !== null) {
            $mapping['full_name'] = null;
        }

        return $mapping;
    }

    public static function normalizeHeader(string $header): string
    {
        return (string) preg_replace('/[^a-z0-9]/', '', mb_strtolower($header));
    }
}
