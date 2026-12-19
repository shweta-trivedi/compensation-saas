<?php

namespace App\Domain\Imports\Employees;

use App\Domain\Employees\Models\Employee;
use App\Domain\Imports\Models\ImportBatch;
use App\Domain\Imports\Models\ImportRow;
use App\Domain\Imports\Parsing\ChoiceParser;
use App\Domain\Imports\Parsing\DateParser;
use App\Domain\Imports\Parsing\InvalidValue;
use App\Domain\Imports\Parsing\MoneyParser;
use App\Domain\Imports\RowAction;
use App\Domain\Organization\Models\Department;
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
 */
final class EmployeeImportPlanner
{
    /** Reference data types that can be auto-created, keyed by field. */
    public const REFERENCE_FIELDS = [
        'department' => Department::class,
        'location' => Location::class,
        'job_family' => JobFamily::class,
        'job_level' => JobLevel::class,
    ];

    /** @var array<string, array<string, string>> field => lowercased name => display name */
    private array $existingReference = [];

    /** @var array<string, array<string, string>> field => lowercased name => display name (to create) */
    private array $newReference = [];

    /** @var array<string, Employee> employee_code (lowercased) => employee */
    private array $existingByCode = [];

    /** @var array<string, string|null> lowercased location name => currency */
    private array $locationCurrencies = [];

    /**
     * @param  Collection<int, ImportRow>  $rows
     * @return array{new_reference: array<string, list<string>>, counts: array<string, int>}
     */
    public function plan(ImportBatch $batch, Tenant $tenant, Collection $rows): array
    {
        $this->loadExisting();

        $mapping = $batch->mapping;
        $order = (string) $batch->option('date_order', DateParser::DMY);
        $defaultSalaryDate = CarbonImmutable::parse((string) $batch->option('salary_effective_date', now()->toDateString()));
        $autoCreate = (bool) $batch->option('auto_create', true);

        // Pass 1: clean each row on its own.
        foreach ($rows as $row) {
            $this->normalizeRow($row, $mapping, $order);
        }

        // Pass 2: checks across rows and against the database.
        $this->checkDuplicates($rows, 'employee_code', 'Employee ID');
        $this->checkDuplicates($rows, 'email', 'Email');
        $this->checkEmailsAgainstDatabase($rows);
        $this->checkReferenceData($rows, $autoCreate);
        $this->checkManagers($rows);

        // Pass 3: decide the action and what changes.
        foreach ($rows as $row) {
            $this->decide($row, $tenant, $defaultSalaryDate);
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

    private function loadExisting(): void
    {
        foreach (self::REFERENCE_FIELDS as $field => $model) {
            $column = $field === 'job_level' ? 'code' : 'name';
            $this->existingReference[$field] = $model::query()->pluck($column)
                ->mapWithKeys(fn ($name) => [mb_strtolower((string) $name) => (string) $name])->all();
            $this->newReference[$field] = [];
        }

        $this->existingByCode = Employee::withTrashed()
            ->with(['department', 'location', 'jobFamily', 'jobLevel', 'manager', 'currentCompensation'])
            ->get()
            ->keyBy(fn (Employee $e) => mb_strtolower($e->employee_code))
            ->all();
    }

    /**
     * @param  array<string, string|null>  $mapping
     */
    private function normalizeRow(ImportRow $row, array $mapping, string $order): void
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

        $n['job_title'] = $text('job_title', 150);
        foreach (array_keys(self::REFERENCE_FIELDS) as $field) {
            $n[$field] = $text($field, $field === 'job_level' ? 50 : 150);
        }
        $n['manager_code'] = $text('manager_code', 50);

        foreach (['employment_type', 'status'] as $field) {
            $v = $value($field);
            try {
                $n[$field] = match (true) {
                    $v === null => null,
                    $field === 'status' => ChoiceParser::status($v)->value,
                    default => ChoiceParser::employmentType($v)->value,
                };
            } catch (InvalidValue $e) {
                $errors[] = ['field' => $field, 'message' => $e->getMessage()];
                $n[$field] = null;
            }
        }

        foreach (['hire_date', 'termination_date', 'salary_effective_date'] as $field) {
            $v = $value($field);
            try {
                $n[$field] = $v === null ? null : DateParser::parse($v, $order)->toDateString();
            } catch (InvalidValue $e) {
                $errors[] = ['field' => $field, 'message' => EmployeeFields::label($field).': '.$e->getMessage()];
                $n[$field] = null;
            }
        }
        if ($n['hire_date'] === null && ! $this->hasError($errors, 'hire_date')) {
            $errors[] = ['field' => 'hire_date', 'message' => 'Hire date is missing'];
        }
        if ($n['hire_date'] !== null && $n['termination_date'] !== null && $n['termination_date'] < $n['hire_date']) {
            $errors[] = ['field' => 'termination_date', 'message' => 'Termination date is before the hire date'];
        }
        if ($n['status'] === 'terminated' && $n['termination_date'] === null) {
            $warnings[] = ['field' => 'termination_date', 'message' => 'Status is terminated but there is no termination date'];
        }
        if ($n['termination_date'] !== null && $n['status'] === null) {
            $n['status'] = 'terminated';
        }

        $salary = $value('base_salary');
        try {
            $n['base_salary'] = $salary === null ? null : MoneyParser::parse($salary);
            if ($n['base_salary'] !== null && BigDecimal::of($n['base_salary'])->isLessThanOrEqualTo(0)) {
                $errors[] = ['field' => 'base_salary', 'message' => 'Base salary must be more than zero'];
                $n['base_salary'] = null;
            } elseif ($n['base_salary'] !== null && BigDecimal::of($n['base_salary'])->isGreaterThan('9999999999999')) {
                $errors[] = ['field' => 'base_salary', 'message' => 'Base salary is too large'];
                $n['base_salary'] = null;
            }
        } catch (InvalidValue $e) {
            $errors[] = ['field' => 'base_salary', 'message' => 'Base salary: '.$e->getMessage()];
            $n['base_salary'] = null;
        }

        $currency = $value('currency');
        if ($currency !== null) {
            $currency = mb_strtoupper($currency);
            if (! preg_match('/^[A-Z]{3}$/', $currency)) {
                $errors[] = ['field' => 'currency', 'message' => "\"{$currency}\" is not a 3-letter currency code"];
                $currency = null;
            }
        }
        $n['currency'] = $currency;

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
     * Manager must exist (in the file without errors, or already imported), must not be
     * the employee themself, and the reporting chain must not loop.
     *
     * @param  Collection<int, ImportRow>  $rows
     */
    private function checkManagers(Collection $rows): void
    {
        $fileRows = [];
        foreach ($rows as $row) {
            $code = $row->normalized['employee_code'] ?? null;
            if ($code !== null) {
                $fileRows[mb_strtolower((string) $code)] ??= $row;
            }
        }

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

    private function decide(ImportRow $row, Tenant $tenant, CarbonImmutable $defaultSalaryDate): void
    {
        if ($row->errors !== []) {
            $row->action = RowAction::Skip;

            return;
        }

        $n = $row->normalized;
        $existing = $this->existingByCode[mb_strtolower((string) $n['employee_code'])] ?? null;

        // Salary: currency defaults to location, then company. Effective date never before hire.
        if ($n['base_salary'] !== null) {
            $n['currency'] ??= $this->locationCurrency($n['location'] ?? null, $existing) ?? $tenant->default_currency;
            $hire = $n['hire_date'] ?? $existing?->hire_date->toDateString();
            $from = $n['salary_effective_date'] ?? $defaultSalaryDate->toDateString();
            if ($hire !== null && $from < $hire) {
                $from = $hire;
            }
            $n['salary_effective_date'] = $from;
        }
        $row->normalized = $n;

        if ($existing === null) {
            $row->action = RowAction::Create;

            return;
        }

        $row->employee_id = $existing->id;
        $changes = $this->diff($existing, $n);

        if ($n['base_salary'] !== null) {
            $current = $existing->currentCompensation;
            $new = $n['base_salary'].' '.$n['currency'];
            $old = $current ? BigDecimal::of($current->base_salary)->toScale(2).' '.$current->currency : null;

            if ($old !== $new) {
                if ($current !== null && $n['salary_effective_date'] <= $current->effective_from->toDateString()) {
                    $this->addError($row, 'salary_effective_date', 'The new salary must start after the current salary\'s start date ('.$current->effective_from->toDateString().')');
                    $row->action = RowAction::Skip;

                    return;
                }
                $changes['base_salary'] = [$old, $new];
            }
        }

        if ($existing->trashed()) {
            $changes['restored'] = [null, 'yes'];
        }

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
            'job_title' => $e->job_title,
            'department' => $e->department?->name,
            'location' => $e->location?->name,
            'job_family' => $e->jobFamily?->name,
            'job_level' => $e->jobLevel?->code,
            'manager_code' => $e->manager?->employee_code,
            'employment_type' => $e->employment_type->value,
            'status' => $e->status->value,
            'hire_date' => $e->hire_date->toDateString(),
            'termination_date' => $e->termination_date?->toDateString(),
        ];

        $caseInsensitive = ['email', 'department', 'location', 'job_family', 'job_level', 'manager_code'];
        $changes = [];

        foreach ($current as $field => $old) {
            $new = $n[$field] ?? null;
            if ($new === null) {
                continue;
            }

            $same = in_array($field, $caseInsensitive, true)
                ? mb_strtolower((string) $old) === mb_strtolower((string) $new)
                : (string) $old === (string) $new;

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
