<?php

namespace App\Domain\Imports\Employees;

use App\Domain\Employees\Models\Employee;
use App\Domain\Employees\Models\EmployeePayComponent;
use App\Domain\Employees\Models\EmployeeRating;
use App\Domain\Imports\Models\ImportBatch;
use App\Domain\Imports\Models\ImportRow;
use App\Domain\Imports\Parsing\ChoiceParser;
use App\Domain\Imports\Parsing\CountryParser;
use App\Domain\Imports\Parsing\DateParser;
use App\Domain\Imports\Parsing\InvalidValue;
use App\Domain\Imports\Parsing\MoneyParser;
use App\Domain\Imports\Parsing\PercentParser;
use App\Domain\Imports\RowAction;
use App\Domain\Organization\Models\BusinessUnit;
use App\Domain\Organization\Models\CostCenter;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Division;
use App\Domain\Organization\Models\Grade;
use App\Domain\Organization\Models\JobFamily;
use App\Domain\Organization\Models\JobLevel;
use App\Domain\Organization\Models\Location;
use App\Domain\Tenancy\Models\Tenant;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Works out what an employee import will do, without writing employees:
 * cleans every value, checks rows against each other and the database,
 * and decides per row: create / update / unchanged / skip (errors).
 *
 * Runs for the preview and again inside the commit transaction, so the
 * commit always acts on the current state of the database.
 *
 * What a row will write is left in `normalized`:
 *  - `package`          [base, currency, variable] when a new pay record is needed
 *  - `pay_from`         effective date for pay, variable % and allowances
 *  - `allowance_writes` names of allowances that need a new record
 *  - `custom`           custom fields (column name => value)
 */
final class EmployeeImportPlanner
{
    /** Reference data types that can be auto-created, keyed by field. */
    public const REFERENCE_FIELDS = [
        'department' => Department::class,
        'location' => Location::class,
        'job_family' => JobFamily::class,
        'job_level' => JobLevel::class,
        'grade' => Grade::class,
        'business_unit' => BusinessUnit::class,
        'division' => Division::class,
        'cost_center' => CostCenter::class,
    ];

    /** Reference types matched by `code` instead of `name`. */
    public const CODE_FIELDS = ['job_level', 'grade'];

    public const APPROVER_FIELDS = ['approver_1_code', 'approver_2_code', 'approver_3_code'];

    /** Plain text fields: field => max length. */
    private const TEXT_FIELDS = [
        'job_title' => 150, 'sub_function' => 150, 'employee_group' => 100, 'employee_role' => 100,
        'city' => 100, 'manager_code' => 50, 'approver_1_code' => 50, 'approver_2_code' => 50,
        'approver_3_code' => 50, 'performance_rating' => 100,
    ];

    /** @var array<string, array<string, string>> field => lowercased name => display name */
    private array $existingReference = [];

    /** @var array<string, array<string, string>> field => lowercased name => display name (to create) */
    private array $newReference = [];

    /** @var array<string, Employee> employee_code (lowercased) => employee */
    private array $existingByCode = [];

    /** @var array<int, string> employee id => rating for the import's period */
    private array $existingRatings = [];

    /** @var array<string, string|null> lowercased location name => currency */
    private array $locationCurrencies = [];

    /**
     * @param  Collection<int, ImportRow>  $rows
     * @return array{new_reference: array<string, list<string>>, counts: array<string, int>}
     */
    public function plan(ImportBatch $batch, Tenant $tenant, Collection $rows): array
    {
        $period = (string) $batch->option('rating_period', (string) now()->year);
        $this->loadExisting($period);

        $mapping = $batch->mapping;
        /** @var array<string, string> $extras */
        $extras = (array) $batch->option('extras', []);
        $order = (string) $batch->option('date_order', DateParser::DMY);
        $defaultPayDate = CarbonImmutable::parse((string) $batch->option('salary_effective_date', now()->toDateString()));
        $autoCreate = (bool) $batch->option('auto_create', true);

        // Pass 1: clean each row on its own.
        foreach ($rows as $row) {
            $this->normalizeRow($row, $mapping, $extras, $order);
        }

        // Pass 2: checks across rows and against the database.
        $this->checkDuplicates($rows, 'employee_code', 'Employee ID');
        $this->checkDuplicates($rows, 'email', 'Email');
        $this->checkEmailsAgainstDatabase($rows);
        $this->checkReferenceData($rows, $autoCreate);
        $this->checkManagers($rows);
        $this->checkApprovers($rows);

        // Pass 3: decide the action and what changes.
        foreach ($rows as $row) {
            $this->decide($row, $tenant, $defaultPayDate);
        }

        $counts = ['total' => $rows->count(), 'create' => 0, 'update' => 0, 'unchanged' => 0, 'skip' => 0];
        foreach ($rows as $row) {
            $counts[$row->action->value]++;
        }

        return [
            'new_reference' => array_map(fn (array $names) => array_values($names), $this->newReference),
            'counts' => $counts,
        ];
    }

    private function loadExisting(string $period): void
    {
        foreach (self::REFERENCE_FIELDS as $field => $model) {
            $column = in_array($field, self::CODE_FIELDS, true) ? 'code' : 'name';
            $this->existingReference[$field] = $model::query()->pluck($column)
                ->mapWithKeys(fn ($name) => [mb_strtolower((string) $name) => (string) $name])->all();
            $this->newReference[$field] = [];
        }

        $this->existingByCode = Employee::withTrashed()
            ->with([
                'department', 'location', 'jobFamily', 'jobLevel', 'grade', 'businessUnit', 'division', 'costCenter',
                'manager', 'approver1', 'approver2', 'approver3', 'currentCompensation', 'currentPayComponents',
            ])
            ->get()
            ->keyBy(fn (Employee $e) => mb_strtolower($e->employee_code))
            ->all();

        $this->existingRatings = EmployeeRating::query()->where('period', $period)
            ->pluck('rating', 'employee_id')->map(fn ($r) => (string) $r)->all();
    }

    /**
     * @param  array<string, string|null>  $mapping
     * @param  array<string, string>  $extras  file header => custom | allowance
     */
    private function normalizeRow(ImportRow $row, array $mapping, array $extras, string $order): void
    {
        $errors = [];
        $warnings = [];
        $n = [];

        $value = function (string $field) use ($row, $mapping): ?string {
            $header = $mapping[$field] ?? null;

            return $header === null ? null : ($row->raw[$header] ?? null);
        };

        $text = function (string $field, int $max) use ($value, &$errors): ?string {
            $v = $value($field);
            if ($v !== null && mb_strlen($v) > $max) {
                $errors[] = ['field' => $field, 'message' => EmployeeFields::label($field)." is longer than {$max} characters"];

                return null;
            }

            return $v;
        };

        // Runs a parser and turns its failure into a row error.
        $parse = function (string $field, callable $parser, bool $prefix = true) use ($value, &$errors): ?string {
            $v = $value($field);
            if ($v === null) {
                return null;
            }
            try {
                return $parser($v);
            } catch (InvalidValue $e) {
                $errors[] = ['field' => $field, 'message' => ($prefix ? EmployeeFields::label($field).': ' : '').$e->getMessage()];

                return null;
            }
        };

        $n['employee_code'] = $text('employee_code', 50);
        if ($n['employee_code'] === null) {
            $errors[] = ['field' => 'employee_code', 'message' => 'Employee ID is missing'];
        }

        $first = $text('first_name', 100);
        $last = $text('last_name', 100);
        $full = $value('full_name');
        if (($first === null || $last === null) && $full !== null) {
            $parts = preg_split('/\s+/', trim($full)) ?: [];
            $last ??= count($parts) > 1 ? (string) array_pop($parts) : null;
            $first ??= trim(implode(' ', $parts)) ?: null;
        }
        $n['first_name'] = $first;
        $n['last_name'] = $last;
        if ($first === null || $last === null) {
            $errors[] = ['field' => 'first_name', 'message' => 'First and last name are required'];
        }

        $email = $value('email');
        if ($email !== null) {
            $email = mb_strtolower($email);
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = ['field' => 'email', 'message' => "\"{$email}\" is not a valid email"];
                $email = null;
            }
        }
        $n['email'] = $email;

        foreach (self::TEXT_FIELDS as $field => $max) {
            $n[$field] = $text($field, $max);
        }
        foreach (array_keys(self::REFERENCE_FIELDS) as $field) {
            $n[$field] = $text($field, in_array($field, self::CODE_FIELDS, true) ? 50 : 150);
        }

        $n['employment_type'] = $parse('employment_type', fn ($v) => ChoiceParser::employmentType($v)->value, false);
        $n['status'] = $parse('status', fn ($v) => ChoiceParser::status($v)->value, false);
        $n['gender'] = $parse('gender', fn ($v) => ChoiceParser::gender($v)->value, false);
        $n['country'] = $parse('country', fn ($v) => CountryParser::parse($v), false);

        foreach (['hire_date', 'termination_date', 'role_start_date', 'salary_effective_date'] as $field) {
            $n[$field] = $parse($field, fn ($v) => DateParser::parse($v, $order)->toDateString());
        }
        if ($n['hire_date'] === null && ! $this->hasError($errors, 'hire_date')) {
            $errors[] = ['field' => 'hire_date', 'message' => 'Hire date is missing'];
        }
        if ($n['hire_date'] !== null && $n['termination_date'] !== null && $n['termination_date'] < $n['hire_date']) {
            $errors[] = ['field' => 'termination_date', 'message' => 'Termination date is before the hire date'];
        }
        if ($n['hire_date'] !== null && $n['role_start_date'] !== null && $n['role_start_date'] < $n['hire_date']) {
            $warnings[] = ['field' => 'role_start_date', 'message' => 'Role start date is before the hire date'];
        }
        if ($n['status'] === 'terminated' && $n['termination_date'] === null) {
            $warnings[] = ['field' => 'termination_date', 'message' => 'Status is terminated but there is no termination date'];
        }
        if ($n['termination_date'] !== null && $n['status'] === null) {
            $n['status'] = 'terminated';
        }

        $n['base_salary'] = $parse('base_salary', function (string $v): string {
            $amount = MoneyParser::parse($v);
            if (BigDecimal::of($amount)->isLessThanOrEqualTo(0)) {
                throw new InvalidValue('must be more than zero');
            }
            if (BigDecimal::of($amount)->isGreaterThan('9999999999999')) {
                throw new InvalidValue('is too large');
            }

            return $amount;
        });

        $n['variable_target_percent'] = $parse('variable_target_percent', fn ($v) => PercentParser::parse($v));

        $currency = $value('currency');
        if ($currency !== null) {
            $currency = mb_strtoupper($currency);
            if (! preg_match('/^[A-Z]{3}$/', $currency)) {
                $errors[] = ['field' => 'currency', 'message' => "\"{$currency}\" is not a 3-letter currency code"];
                $currency = null;
            }
        }
        $n['currency'] = $currency;

        // Extra columns the user chose to keep.
        $n['custom'] = [];
        $n['allowances'] = [];
        foreach ($extras as $header => $kind) {
            $v = $row->raw[$header] ?? null;
            if ($v === null) {
                continue;
            }
            if ($kind === 'custom') {
                $n['custom'][$header] = mb_substr($v, 0, 500);
            } elseif ($kind === 'allowance') {
                try {
                    $amount = MoneyParser::parse($v);
                    if (BigDecimal::of($amount)->isNegative()) {
                        throw new InvalidValue('cannot be negative');
                    }
                    $n['allowances'][$header] = $amount;
                } catch (InvalidValue $e) {
                    $errors[] = ['field' => null, 'message' => "{$header}: ".$e->getMessage()];
                }
            }
        }

        $row->normalized = $n;
        $row->errors = $errors;
        $row->warnings = $warnings;
        $row->changes = [];
        $row->action = null;
        $row->employee_id = null;
    }

    /**
     * @param  Collection<int, ImportRow>  $rows
     */
    private function checkDuplicates(Collection $rows, string $field, string $label): void
    {
        $firstSeen = [];

        foreach ($rows as $row) {
            $v = $row->normalized[$field] ?? null;
            if ($v === null) {
                continue;
            }

            $key = mb_strtolower((string) $v);
            if (isset($firstSeen[$key])) {
                $this->addError($row, $field, "{$label} \"{$v}\" also appears on row {$firstSeen[$key]}");
            } else {
                $firstSeen[$key] = $row->row_number;
            }
        }
    }

    /**
     * @param  Collection<int, ImportRow>  $rows
     */
    private function checkEmailsAgainstDatabase(Collection $rows): void
    {
        $byEmail = [];
        foreach ($this->existingByCode as $code => $employee) {
            if ($employee->email !== null && $employee->deleted_at === null) {
                $byEmail[mb_strtolower($employee->email)] = $code;
            }
        }

        foreach ($rows as $row) {
            $email = $row->normalized['email'] ?? null;
            $code = mb_strtolower((string) ($row->normalized['employee_code'] ?? ''));

            if ($email !== null && isset($byEmail[$email]) && $byEmail[$email] !== $code) {
                $other = $this->existingByCode[$byEmail[$email]]->employee_code;
                $this->addError($row, 'email', "Email {$email} already belongs to employee {$other}");
            }
        }
    }

    /**
     * @param  Collection<int, ImportRow>  $rows
     */
    private function checkReferenceData(Collection $rows, bool $autoCreate): void
    {
        foreach ($rows as $row) {
            foreach (array_keys(self::REFERENCE_FIELDS) as $field) {
                $name = $row->normalized[$field] ?? null;
                if ($name === null) {
                    continue;
                }

                $key = mb_strtolower((string) $name);
                if (isset($this->existingReference[$field][$key])) {
                    continue;
                }

                if ($autoCreate) {
                    $this->newReference[$field][$key] ??= (string) $name;
                } else {
                    $this->addError($row, $field, EmployeeFields::label($field)." \"{$name}\" does not exist");
                }
            }
        }
    }

    /**
     * @param  Collection<int, ImportRow>  $rows
     * @return array<string, ImportRow> lowercased employee code => first row with it
     */
    private function rowsByCode(Collection $rows): array
    {
        $fileRows = [];
        foreach ($rows as $row) {
            $code = $row->normalized['employee_code'] ?? null;
            if ($code !== null) {
                $fileRows[mb_strtolower((string) $code)] ??= $row;
            }
        }

        return $fileRows;
    }

    /**
     * Manager must exist (in the file without errors, or already imported), must not be
     * the employee themself, and the reporting chain must not loop.
     *
     * @param  Collection<int, ImportRow>  $rows
     */
    private function checkManagers(Collection $rows): void
    {
        $fileRows = $this->rowsByCode($rows);

        // Final reporting lines after this import: database first, file overrides.
        $managerOf = [];
        foreach ($this->existingByCode as $code => $employee) {
            if ($employee->manager !== null) {
                $managerOf[$code] = mb_strtolower($employee->manager->employee_code);
            }
        }
        foreach ($fileRows as $code => $row) {
            if (($row->normalized['manager_code'] ?? null) !== null) {
                $managerOf[$code] = mb_strtolower((string) $row->normalized['manager_code']);
            }
        }

        foreach ($rows as $row) {
            $code = mb_strtolower((string) ($row->normalized['employee_code'] ?? ''));
            $manager = $row->normalized['manager_code'] ?? null;
            if ($manager === null || $code === '') {
                continue;
            }

            $managerKey = mb_strtolower((string) $manager);

            if ($managerKey === $code) {
                $this->addError($row, 'manager_code', 'An employee cannot be their own manager');

                continue;
            }

            $inFile = $fileRows[$managerKey] ?? null;
            if ($inFile === null && ! isset($this->existingByCode[$managerKey])) {
                $this->addError($row, 'manager_code', "Manager \"{$manager}\" was not found in this file or among existing employees");

                continue;
            }

            if ($inFile !== null && $inFile !== $row && $inFile->errors !== [] && ! isset($this->existingByCode[$managerKey])) {
                $this->addError($row, 'manager_code', "Manager \"{$manager}\" (row {$inFile->row_number}) has errors and will not be imported");

                continue;
            }

            // Walk up the chain; coming back to this employee means a loop.
            $seen = [$code => true];
            $current = $managerKey;
            while (isset($managerOf[$current])) {
                if (isset($seen[$current])) {
                    break;
                }
                $seen[$current] = true;
                $current = $managerOf[$current];
                if ($current === $code) {
                    $this->addError($row, 'manager_code', 'The reporting chain loops back to this employee');
                    break;
                }
            }
        }
    }

    /**
     * Approvers must exist (in this file or already imported) and cannot be the employee.
     *
     * @param  Collection<int, ImportRow>  $rows
     */
    private function checkApprovers(Collection $rows): void
    {
        $fileRows = $this->rowsByCode($rows);

        foreach ($rows as $row) {
            $code = mb_strtolower((string) ($row->normalized['employee_code'] ?? ''));

            foreach (self::APPROVER_FIELDS as $field) {
                $approver = $row->normalized[$field] ?? null;
                if ($approver === null) {
                    continue;
                }

                $key = mb_strtolower((string) $approver);
                $label = EmployeeFields::label($field);

                if ($key === $code) {
                    $this->addError($row, $field, "{$label}: an employee cannot approve their own pay");
                } elseif (! isset($fileRows[$key]) && ! isset($this->existingByCode[$key])) {
                    $this->addError($row, $field, "{$label} \"{$approver}\" was not found in this file or among existing employees");
                }
            }
        }
    }

    private function decide(ImportRow $row, Tenant $tenant, CarbonImmutable $defaultPayDate): void
    {
        if ($row->errors !== []) {
            $row->action = RowAction::Skip;

            return;
        }

        $n = $row->normalized;
        $existing = $this->existingByCode[mb_strtolower((string) $n['employee_code'])] ?? null;
        $current = $existing?->currentCompensation;
        $changes = $existing ? $this->diff($existing, $n) : [];

        // ---- Pay: base salary, variable %, allowances --------------------------------
        $hasPay = $n['base_salary'] !== null || $n['variable_target_percent'] !== null || $n['allowances'] !== [];

        if ($hasPay) {
            $n['currency'] ??= $current->currency
                ?? $this->locationCurrency($n['location'] ?? null, $existing)
                ?? $tenant->default_currency;

            $hire = $n['hire_date'] ?? $existing?->hire_date->toDateString();
            $from = $n['salary_effective_date'] ?? $defaultPayDate->toDateString();
            $n['pay_from'] = $hire !== null && $from < $hire ? $hire : $from;
        }

        if ($n['base_salary'] !== null || $n['variable_target_percent'] !== null) {
            $base = $n['base_salary'] ?? ($current ? (string) BigDecimal::of($current->base_salary)->toScale(2) : null);

            if ($base === null) {
                $this->skip($row, 'variable_target_percent', 'Variable pay % needs a base salary');

                return;
            }

            $variable = $n['variable_target_percent'] ?? $current?->variable_target_percent;
            $variable = $variable === null ? null : (string) BigDecimal::of($variable)->toScale(2);
            $oldBase = $current ? BigDecimal::of($current->base_salary)->toScale(2).' '.$current->currency : null;
            $oldVariable = $current?->variable_target_percent === null ? null : (string) BigDecimal::of($current->variable_target_percent)->toScale(2);
            $newBase = $base.' '.$n['currency'];

            if ($oldBase !== $newBase || $oldVariable !== $variable) {
                if ($current !== null && $n['pay_from'] <= $current->effective_from->toDateString()) {
                    $this->skip($row, 'salary_effective_date', 'New pay must start after the current pay\'s start date ('.$current->effective_from->toDateString().')');

                    return;
                }
                $n['package'] = ['base' => $base, 'currency' => $n['currency'], 'variable' => $variable];
                if ($existing !== null) {
                    if ($oldBase !== $newBase) {
                        $changes['base_salary'] = [$oldBase, $newBase];
                    }
                    if ($oldVariable !== $variable) {
                        $changes['variable_target_percent'] = [$oldVariable, $variable];
                    }
                }
            }
        }

        $n['allowance_writes'] = [];
        if ($n['allowances'] !== []) {
            $currentAllowances = $existing?->currentPayComponents
                ->keyBy(fn (EmployeePayComponent $c) => mb_strtolower($c->name)) ?? collect();

            foreach ($n['allowances'] as $name => $amount) {
                /** @var EmployeePayComponent|null $old */
                $old = $currentAllowances->get(mb_strtolower($name));
                $oldText = $old ? BigDecimal::of($old->amount)->toScale(2).' '.$old->currency : null;
                $newText = $amount.' '.$n['currency'];

                if ($oldText === $newText) {
                    continue;
                }
                if ($old !== null && $n['pay_from'] <= $old->effective_from->toDateString()) {
                    $this->skip($row, null, "{$name}: the new amount must start after the current one ({$old->effective_from->toDateString()})");

                    return;
                }
                $n['allowance_writes'][] = $name;
                if ($existing !== null) {
                    $changes["allowance:{$name}"] = [$oldText, $newText];
                }
            }
        }

        // ---- Custom fields and rating ---------------------------------------------------
        if ($existing !== null) {
            foreach ($n['custom'] as $key => $v) {
                $old = $existing->custom_fields[$key] ?? null;
                if ((string) $old !== (string) $v) {
                    $changes["custom:{$key}"] = [$old, $v];
                }
            }

            if ($n['performance_rating'] !== null) {
                $old = $this->existingRatings[$existing->id] ?? null;
                if ($old !== $n['performance_rating']) {
                    $changes['performance_rating'] = [$old, $n['performance_rating']];
                }
            }
        }

        $row->normalized = $n;

        if ($existing === null) {
            $row->action = RowAction::Create;

            return;
        }

        if ($existing->trashed()) {
            $changes['restored'] = [null, 'yes'];
        }

        $row->employee_id = $existing->id;
        $row->changes = $changes;
        $row->action = $changes === [] ? RowAction::Unchanged : RowAction::Update;
    }

    /**
     * Compare mapped, non-empty values with the employee. Empty cells never clear data.
     *
     * @param  array<string, mixed>  $n
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    private function diff(Employee $e, array $n): array
    {
        $current = [
            'first_name' => $e->first_name,
            'last_name' => $e->last_name,
            'email' => $e->email,
            'gender' => $e->gender?->value,
            'job_title' => $e->job_title,
            'employee_role' => $e->employee_role,
            'job_family' => $e->jobFamily?->name,
            'sub_function' => $e->sub_function,
            'job_level' => $e->jobLevel?->code,
            'grade' => $e->grade?->code,
            'employment_type' => $e->employment_type->value,
            'employee_group' => $e->employee_group,
            'status' => $e->status->value,
            'hire_date' => $e->hire_date->toDateString(),
            'role_start_date' => $e->role_start_date?->toDateString(),
            'termination_date' => $e->termination_date?->toDateString(),
            'business_unit' => $e->businessUnit?->name,
            'division' => $e->division?->name,
            'department' => $e->department?->name,
            'cost_center' => $e->costCenter?->name,
            'location' => $e->location?->name,
            'city' => $e->city,
            'country' => $e->country_code,
            'manager_code' => $e->manager?->employee_code,
            'approver_1_code' => $e->approver1?->employee_code,
            'approver_2_code' => $e->approver2?->employee_code,
            'approver_3_code' => $e->approver3?->employee_code,
        ];

        $caseSensitive = ['first_name', 'last_name', 'job_title', 'employee_role', 'sub_function', 'employee_group', 'city'];
        $changes = [];

        foreach ($current as $field => $old) {
            $new = $n[$field] ?? null;
            if ($new === null) {
                continue;
            }

            $same = in_array($field, $caseSensitive, true)
                ? (string) $old === (string) $new
                : mb_strtolower((string) $old) === mb_strtolower((string) $new);

            if (! $same) {
                $changes[$field] = [$old, $new];
            }
        }

        return $changes;
    }

    private function locationCurrency(?string $locationName, ?Employee $existing): ?string
    {
        if ($locationName === null) {
            return $existing?->location?->currency;
        }

        $key = mb_strtolower($locationName);

        if (! array_key_exists($key, $this->locationCurrencies)) {
            $currency = Location::query()->whereRaw('lower(name) = ?', [$key])->value('currency');
            $this->locationCurrencies[$key] = is_string($currency) ? $currency : null;
        }

        return $this->locationCurrencies[$key];
    }

    private function skip(ImportRow $row, ?string $field, string $message): void
    {
        $this->addError($row, $field, $message);
        $row->action = RowAction::Skip;
        $row->changes = [];
    }

    private function addError(ImportRow $row, ?string $field, string $message): void
    {
        $errors = $row->errors;
        $errors[] = ['field' => $field, 'message' => $message];
        $row->errors = $errors;
    }

    /**
     * @param  list<array{field: string|null, message: string}>  $errors
     */
    private function hasError(array $errors, string $field): bool
    {
        foreach ($errors as $error) {
            if ($error['field'] === $field) {
                return true;
            }
        }

        return false;
    }

    /**
     * The employee (if any) a row's Employee ID refers to.
     */
    public function existingEmployee(string $code): ?Employee
    {
        return $this->existingByCode[mb_strtolower($code)] ?? null;
    }

    /**
     * @return array<string, array<string, string>>
     */
    public function newReference(): array
    {
        return $this->newReference;
    }
}
