<?php

namespace App\Domain\Imports\Employees;

/**
 * The fields an employee import understands, with the column headers we recognise
 * automatically. Header matching ignores case, spaces and punctuation.
 */
final class EmployeeFields
{
    /**
     * Sections group the fields on the column-matching screen.
     *
     * @return array<string, array{section: string, label: string, required: bool, help: string, aliases: list<string>}>
     */
    public static function all(): array
    {
        return [
            'employee_code' => [
                'section' => 'Basics', 'label' => 'Employee ID', 'required' => true,
                'help' => 'The ID from your HR system. Used to match employees on re-import.',
                'aliases' => ['employee id', 'emp id', 'employee number', 'emp no', 'employee no', 'employee code', 'emp code', 'staff id', 'staff number', 'worker id', 'personnel number', 'employee unique id', 'id'],
            ],
            'first_name' => [
                'section' => 'Basics', 'label' => 'First name', 'required' => false,
                'help' => 'Required unless "Full name" is mapped.',
                'aliases' => ['first name', 'firstname', 'given name', 'forename', 'first'],
            ],
            'last_name' => [
                'section' => 'Basics', 'label' => 'Last name', 'required' => false,
                'help' => 'Required unless "Full name" is mapped.',
                'aliases' => ['last name', 'lastname', 'surname', 'family name', 'last'],
            ],
            'full_name' => [
                'section' => 'Basics', 'label' => 'Full name', 'required' => false,
                'help' => 'Use when first and last names are in one column; split at the last space.',
                'aliases' => ['full name', 'name', 'employee name', 'emp name', 'emp full name', 'employee full name', 'display name'],
            ],
            'email' => [
                'section' => 'Basics', 'label' => 'Email', 'required' => false,
                'help' => '',
                'aliases' => ['email', 'e-mail', 'work email', 'email address', 'official email', 'company email'],
            ],
            'gender' => [
                'section' => 'Basics', 'label' => 'Gender', 'required' => false,
                'help' => 'Sensitive: only HR and Org Admins can see it. Used for pay-equity checks.',
                'aliases' => ['gender', 'sex'],
            ],
            'job_title' => [
                'section' => 'Job', 'label' => 'Job title / Designation', 'required' => false,
                'help' => '',
                'aliases' => ['job title', 'title', 'designation', 'position', 'role', 'position title'],
            ],
            'employee_role' => [
                'section' => 'Job', 'label' => 'Employee role', 'required' => false,
                'help' => 'e.g. Asst Mgr, DGM.',
                'aliases' => ['employee role', 'emp role', 'role level', 'role band'],
            ],
            'job_family' => [
                'section' => 'Job', 'label' => 'Job family / Function', 'required' => false,
                'help' => 'Matched by name.',
                'aliases' => ['job family', 'family', 'function', 'job function'],
            ],
            'sub_function' => [
                'section' => 'Job', 'label' => 'Sub-function', 'required' => false,
                'help' => '',
                'aliases' => ['sub function', 'subfunction', 'sub-function', 'sub family', 'job sub family'],
            ],
            'job_level' => [
                'section' => 'Job', 'label' => 'Job level', 'required' => false,
                'help' => 'Matched by code, e.g. L3.',
                'aliases' => ['job level', 'level', 'career level'],
            ],
            'grade' => [
                'section' => 'Job', 'label' => 'Grade', 'required' => false,
                'help' => 'Matched by code, e.g. G5 or 3B.',
                'aliases' => ['grade', 'pay grade', 'job grade', 'band', 'salary grade'],
            ],
            'employment_type' => [
                'section' => 'Job', 'label' => 'Employment type', 'required' => false,
                'help' => 'Full-time, part-time or contract.',
                'aliases' => ['employment type', 'employee type', 'worker type', 'contract type', 'type'],
            ],
            'employee_group' => [
                'section' => 'Job', 'label' => 'Employee group', 'required' => false,
                'help' => 'e.g. Regular, Expat, Intern.',
                'aliases' => ['employee group', 'emp group', 'employee category', 'staff category', 'category', 'employee class'],
            ],
            'status' => [
                'section' => 'Job', 'label' => 'Status', 'required' => false,
                'help' => 'Active, on leave or terminated.',
                'aliases' => ['status', 'employment status', 'employee status'],
            ],
            'hire_date' => [
                'section' => 'Job', 'label' => 'Hire date', 'required' => true,
                'help' => '',
                'aliases' => ['hire date', 'date of joining', 'doj', 'joining date', 'start date', 'date hired', 'join date', 'original hire date'],
            ],
            'role_start_date' => [
                'section' => 'Job', 'label' => 'Role start date', 'required' => false,
                'help' => 'When the employee started their current role (for tenure in role).',
                'aliases' => ['role start date', 'date in role', 'current role start date', 'position start date', 'date of last promotion', 'last promotion date', 'role effective date'],
            ],
            'termination_date' => [
                'section' => 'Job', 'label' => 'Termination date', 'required' => false,
                'help' => '',
                'aliases' => ['termination date', 'leaving date', 'exit date', 'end date', 'last working day', 'date of leaving', 'dol'],
            ],
            'business_unit' => [
                'section' => 'Organization', 'label' => 'Business unit', 'required' => false,
                'help' => 'Matched by name.',
                'aliases' => ['business unit', 'bu', 'group', 'business group', 'entity', 'company'],
            ],
            'division' => [
                'section' => 'Organization', 'label' => 'Division', 'required' => false,
                'help' => 'Matched by name.',
                'aliases' => ['division', 'region', 'zone'],
            ],
            'department' => [
                'section' => 'Organization', 'label' => 'Department', 'required' => false,
                'help' => 'Matched by name.',
                'aliases' => ['department', 'dept', 'department name', 'team'],
            ],
            'cost_center' => [
                'section' => 'Organization', 'label' => 'Cost center', 'required' => false,
                'help' => 'Matched by name or code.',
                'aliases' => ['cost center', 'cost centre', 'cost center code', 'cost centre code', 'cc'],
            ],
            'location' => [
                'section' => 'Organization', 'label' => 'Location / Office', 'required' => false,
                'help' => 'Matched by name.',
                'aliases' => ['location', 'office', 'work location', 'site', 'base location', 'office location'],
            ],
            'city' => [
                'section' => 'Organization', 'label' => 'City', 'required' => false,
                'help' => '',
                'aliases' => ['city', 'work city', 'town'],
            ],
            'country' => [
                'section' => 'Organization', 'label' => 'Country', 'required' => false,
                'help' => '2-letter code (IN, US) or name (India).',
                'aliases' => ['country', 'country code', 'work country', 'country name'],
            ],
            'manager_code' => [
                'section' => 'Organization', 'label' => 'Manager Employee ID', 'required' => false,
                'help' => 'The manager\'s Employee ID (in this file or already imported).',
                'aliases' => ['manager id', 'manager employee id', 'manager emp id', 'reports to', 'reporting manager id', 'supervisor id', 'line manager id', 'manager code', 'manager'],
            ],
            'approver_1_code' => [
                'section' => 'Organization', 'label' => 'Approver 1 Employee ID', 'required' => false,
                'help' => 'First approver in salary reviews.',
                'aliases' => ['approver 1', 'approver1', 'approver 1 id', 'approver 1 unique id', 'approver 1 employee id', 'first approver', 'level 1 approver', 'l1 approver'],
            ],
            'approver_2_code' => [
                'section' => 'Organization', 'label' => 'Approver 2 Employee ID', 'required' => false,
                'help' => '',
                'aliases' => ['approver 2', 'approver2', 'approver 2 id', 'approver 2 unique id', 'approver 2 employee id', 'second approver', 'level 2 approver', 'l2 approver'],
            ],
            'approver_3_code' => [
                'section' => 'Organization', 'label' => 'Approver 3 Employee ID', 'required' => false,
                'help' => '',
                'aliases' => ['approver 3', 'approver3', 'approver 3 id', 'approver 3 unique id', 'approver 3 employee id', 'third approver', 'level 3 approver', 'l3 approver'],
            ],
            'base_salary' => [
                'section' => 'Pay', 'label' => 'Base salary (annual)', 'required' => false,
                'help' => 'Annual amount, e.g. 85000, 1,20,000.50, €85.000,00 or 95k.',
                'aliases' => ['base salary', 'salary', 'annual salary', 'base pay', 'annual base', 'ctc', 'fixed pay', 'basic salary', 'current salary', 'annual base salary', 'current fixed salary'],
            ],
            'currency' => [
                'section' => 'Pay', 'label' => 'Currency', 'required' => false,
                'help' => 'ISO code, e.g. USD. Defaults to the location or company currency.',
                'aliases' => ['currency', 'salary currency', 'pay currency', 'ccy'],
            ],
            'variable_target_percent' => [
                'section' => 'Pay', 'label' => 'Variable pay target %', 'required' => false,
                'help' => 'Target bonus as % of base, e.g. 10 or 10%.',
                'aliases' => ['variable pay %', 'variable pay percent', 'variable %', 'variable target', 'variable target %', 'target bonus %', 'target bonus', 'bonus %', 'bonus target', 'incentive %', 'vp %'],
            ],
            'salary_effective_date' => [
                'section' => 'Pay', 'label' => 'Pay effective date', 'required' => false,
                'help' => 'When salary, variable % and allowances take effect. Defaults to the date chosen for this import.',
                'aliases' => ['salary effective date', 'effective date', 'salary date', 'effective from', 'pay effective date'],
            ],
            'performance_rating' => [
                'section' => 'Performance', 'label' => 'Performance rating', 'required' => false,
                'help' => 'Saved for the rating period chosen below.',
                'aliases' => ['performance rating', 'rating', 'perf rating', 'appraisal rating', 'performance', 'performance rating for this year', 'annual rating'],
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

    /**
     * Suggest what to do with columns that are not matched to a field:
     * columns named like an allowance are kept as allowances, the rest are ignored.
     *
     * @param  list<string>  $headers
     * @param  array<string, string|null>  $mapping
     * @return array<string, string> header => allowance
     */
    public static function suggestExtras(array $headers, array $mapping): array
    {
        $used = array_filter($mapping);
        $extras = [];

        foreach ($headers as $header) {
            if (! in_array($header, $used, true) && preg_match('/allowance|\\ballow\\b|\\bhra\\b|\\blta\\b/i', $header)) {
                $extras[$header] = 'allowance';
            }
        }

        return $extras;
    }

    public static function normalizeHeader(string $header): string
    {
        return (string) preg_replace('/[^a-z0-9]/', '', mb_strtolower($header));
    }
}
