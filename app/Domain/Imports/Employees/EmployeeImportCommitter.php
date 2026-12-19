<?php

namespace App\Domain\Imports\Employees;

use App\Domain\Employees\CompensationReason;
use App\Domain\Employees\EmployeeSource;
use App\Domain\Employees\Models\Employee;
use App\Domain\Employees\Models\EmployeeCompensation;
use App\Domain\Employees\Models\EmployeePayComponent;
use App\Domain\Employees\Models\EmployeeRating;
use App\Domain\Imports\ImportStatus;
use App\Domain\Imports\Models\ImportBatch;
use App\Domain\Imports\Models\ImportRow;
use App\Domain\Imports\RowAction;
use App\Domain\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Applies an employee import. Everything happens in one transaction: either the
 * whole import is saved, or nothing is. The plan is re-made inside the transaction
 * so it reflects the database at this moment, not when the preview was shown.
 */
final class EmployeeImportCommitter
{
    /** Advisory lock namespace for employee imports (second key is the tenant id). */
    public const LOCK_KEY = 72001;

    /** Employee columns that point at another employee, keyed by import field. */
    private const PEOPLE_LINKS = [
        'manager_code' => 'manager_id',
        'approver_1_code' => 'approver_1_id',
        'approver_2_code' => 'approver_2_id',
        'approver_3_code' => 'approver_3_id',
    ];

    public function __construct(private readonly EmployeeImportStore $store) {}

    public function commit(ImportBatch $batch, Tenant $tenant): void
    {
        DB::transaction(function () use ($batch, $tenant): void {
            // One import at a time per company.
            DB::select('SELECT pg_advisory_xact_lock(?, ?)', [self::LOCK_KEY, $tenant->id]);

            $rows = $batch->rows()->get();
            $planner = new EmployeeImportPlanner;
            $result = $planner->plan($batch, $tenant, $rows);

            $referenceIds = $this->createReferenceData($planner->newReference());
            $idsByCode = $this->saveEmployees($rows, $planner, $referenceIds);
            $this->savePeopleLinks($rows, $idsByCode);
            $this->saveCompensation($rows, $batch);
            $this->saveAllowances($rows, $batch);
            $this->saveRatings($rows, $batch);

            $this->store->saveRows($rows);

            $batch->fill([
                'status' => ImportStatus::Completed,
                'summary' => $result,
                'total_rows' => $result['counts']['total'],
                'error_rows' => $result['counts']['skip'],
                'created_count' => $result['counts']['create'],
                'updated_count' => $result['counts']['update'],
                'unchanged_count' => $result['counts']['unchanged'],
                'committed_at' => now(),
                'error_message' => null,
            ])->save();
        });
    }

    /**
     * @param  array<string, array<string, string>>  $newReference
     * @return array<string, array<string, int>> field => lowercased name => id
     */
    private function createReferenceData(array $newReference): array
    {
        $ids = [];

        foreach (EmployeeImportPlanner::REFERENCE_FIELDS as $field => $model) {
            $byCode = in_array($field, EmployeeImportPlanner::CODE_FIELDS, true);
            $column = $byCode ? 'code' : 'name';
            $nextRank = $byCode ? (int) $model::query()->max('rank') : 0;

            foreach ($newReference[$field] ?? [] as $name) {
                $model::query()->create($byCode ? ['code' => $name, 'name' => $name, 'rank' => ++$nextRank] : ['name' => $name]);
            }

            $ids[$field] = $model::query()->get(['id', $column])
                ->mapWithKeys(fn (Model $m) => [mb_strtolower((string) $m->getAttribute($column)) => (int) $m->getKey()])
                ->all();
        }

        return $ids;
    }

    /**
     * @param  Collection<int, ImportRow>  $rows
     * @param  array<string, array<string, int>>  $referenceIds
     * @return array<string, int> lowercased employee_code => employee id
     */
    private function saveEmployees(Collection $rows, EmployeeImportPlanner $planner, array $referenceIds): array
    {
        $idsByCode = Employee::withTrashed()->pluck('id', 'employee_code')
            ->mapWithKeys(fn ($id, $code) => [mb_strtolower((string) $code) => (int) $id])->all();

        foreach ($rows as $row) {
            if (! in_array($row->action, [RowAction::Create, RowAction::Update], true)) {
                continue;
            }

            $n = $row->normalized;
            $attributes = [
                'first_name' => $n['first_name'],
                'last_name' => $n['last_name'],
                'email' => $n['email'],
                'gender' => $n['gender'],
                'job_title' => $n['job_title'],
                'employee_role' => $n['employee_role'],
                'sub_function' => $n['sub_function'],
                'employee_group' => $n['employee_group'],
                'employment_type' => $n['employment_type'],
                'status' => $n['status'],
                'hire_date' => $n['hire_date'],
                'role_start_date' => $n['role_start_date'],
                'termination_date' => $n['termination_date'],
                'city' => $n['city'],
                'country_code' => $n['country'],
            ];
            foreach (array_keys(EmployeeImportPlanner::REFERENCE_FIELDS) as $field) {
                $attributes["{$field}_id"] = $this->refId($referenceIds, $field, $n[$field]);
            }
            $attributes = array_filter($attributes, fn ($v) => $v !== null); // empty cells never clear data

            $employee = $planner->existingEmployee((string) $n['employee_code']);

            if ($employee === null) {
                $employee = Employee::create([
                    'employee_code' => $n['employee_code'],
                    'source' => EmployeeSource::Import,
                    'custom_fields' => (object) $n['custom'],
                    ...$attributes,
                ]);
            } else {
                $employee->fill($attributes);
                if ($n['custom'] !== []) {
                    $employee->custom_fields = [...$employee->custom_fields, ...$n['custom']];
                }
                if ($employee->trashed()) {
                    $employee->deleted_at = null;
                }
                $employee->save();
            }

            $row->employee_id = $employee->id;
            $idsByCode[mb_strtolower($employee->employee_code)] = $employee->id;
        }

        return $idsByCode;
    }

    /**
     * Manager and approvers are set after all employees exist, so they can appear
     * later in the file. One UPDATE per (column, person) instead of one per employee.
     *
     * @param  Collection<int, ImportRow>  $rows
     * @param  array<string, int>  $idsByCode
     */
    private function savePeopleLinks(Collection $rows, array $idsByCode): void
    {
        foreach (self::PEOPLE_LINKS as $field => $column) {
            $byPerson = [];
            foreach ($rows as $row) {
                $code = $row->normalized[$field] ?? null;
                $personId = $code === null ? null : ($idsByCode[mb_strtolower((string) $code)] ?? null);
                if ($personId === null || $row->employee_id === null || ! in_array($row->action, [RowAction::Create, RowAction::Update], true)) {
                    continue;
                }
                $byPerson[$personId][] = $row->employee_id;
            }

            foreach ($byPerson as $personId => $employeeIds) {
                foreach (array_chunk($employeeIds, 1000) as $chunk) {
                    Employee::withTrashed()->whereKey($chunk)->update([$column => $personId]);
                }
            }
        }
    }

    /**
     * New pay record (base, currency, variable %). A change closes the current
     * record the day before and opens a new one: history is never overwritten.
     *
     * @param  Collection<int, ImportRow>  $rows
     */
    private function saveCompensation(Collection $rows, ImportBatch $batch): void
    {
        $now = now();
        $inserts = [];

        foreach ($rows as $row) {
            $package = $row->normalized['package'] ?? null;
            $isNew = $row->action === RowAction::Create;
            if ($package === null || $row->employee_id === null || ! in_array($row->action, [RowAction::Create, RowAction::Update], true)) {
                continue;
            }

            $from = CarbonImmutable::parse((string) $row->normalized['pay_from']);

            if (! $isNew) {
                EmployeeCompensation::query()
                    ->where('employee_id', $row->employee_id)
                    ->whereNull('effective_to')
                    ->update(['effective_to' => $from->subDay()->toDateString()]);
            }

            $inserts[] = [
                'tenant_id' => $batch->tenant_id,
                'employee_id' => $row->employee_id,
                'effective_from' => $from->toDateString(),
                'effective_to' => null,
                'base_salary' => $package['base'],
                'currency' => $package['currency'],
                'variable_target_percent' => $package['variable'],
                'reason' => ($isNew ? CompensationReason::Import : CompensationReason::Adjustment)->value,
                'import_batch_id' => $batch->id,
                'created_by' => $batch->created_by,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($inserts, 500) as $chunk) {
            EmployeeCompensation::query()->insert($chunk);
        }
    }

    /**
     * @param  Collection<int, ImportRow>  $rows
     */
    private function saveAllowances(Collection $rows, ImportBatch $batch): void
    {
        $now = now();
        $inserts = [];

        foreach ($rows as $row) {
            $n = $row->normalized;
            $names = $n['allowance_writes'] ?? [];
            if ($names === [] || $row->employee_id === null || ! in_array($row->action, [RowAction::Create, RowAction::Update], true)) {
                continue;
            }

            $from = CarbonImmutable::parse((string) $n['pay_from']);

            foreach ($names as $name) {
                if ($row->action === RowAction::Update) {
                    EmployeePayComponent::query()
                        ->where('employee_id', $row->employee_id)
                        ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
                        ->whereNull('effective_to')
                        ->update(['effective_to' => $from->subDay()->toDateString()]);
                }

                $inserts[] = [
                    'tenant_id' => $batch->tenant_id,
                    'employee_id' => $row->employee_id,
                    'name' => mb_substr($name, 0, 100),
                    'amount' => $n['allowances'][$name],
                    'currency' => $n['currency'],
                    'effective_from' => $from->toDateString(),
                    'effective_to' => null,
                    'import_batch_id' => $batch->id,
                    'created_by' => $batch->created_by,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        foreach (array_chunk($inserts, 500) as $chunk) {
            EmployeePayComponent::query()->insert($chunk);
        }
    }

    /**
     * @param  Collection<int, ImportRow>  $rows
     */
    private function saveRatings(Collection $rows, ImportBatch $batch): void
    {
        $period = (string) $batch->option('rating_period', (string) now()->year);
        $now = now();

        $values = $rows
            ->filter(fn (ImportRow $row) => ($row->normalized['performance_rating'] ?? null) !== null
                && $row->employee_id !== null
                && in_array($row->action, [RowAction::Create, RowAction::Update], true))
            ->map(fn (ImportRow $row) => [
                'tenant_id' => $batch->tenant_id,
                'employee_id' => $row->employee_id,
                'period' => $period,
                'rating' => $row->normalized['performance_rating'],
                'import_batch_id' => $batch->id,
                'created_at' => $now,
                'updated_at' => $now,
            ])
            ->values();

        foreach ($values->chunk(500) as $chunk) {
            EmployeeRating::query()->upsert($chunk->values()->all(), ['employee_id', 'period'], ['rating', 'import_batch_id', 'updated_at']);
        }
    }

    /**
     * @param  array<string, array<string, int>>  $referenceIds
     */
    private function refId(array $referenceIds, string $field, mixed $name): ?int
    {
        return $name === null ? null : ($referenceIds[$field][mb_strtolower((string) $name)] ?? null);
    }
}
