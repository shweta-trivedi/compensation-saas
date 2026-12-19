<?php

namespace App\Domain\Imports\Employees;

use App\Domain\Employees\CompensationReason;
use App\Domain\Employees\EmployeeSource;
use App\Domain\Employees\Models\Employee;
use App\Domain\Employees\Models\EmployeeCompensation;
use App\Domain\Imports\ImportStatus;
use App\Domain\Imports\Models\ImportBatch;
use App\Domain\Imports\Models\ImportRow;
use App\Domain\Imports\RowAction;
use App\Domain\Organization\Models\JobLevel;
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
            $this->saveManagers($rows, $idsByCode);
            $this->saveSalaries($rows, $batch);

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
        $nextRank = (int) JobLevel::query()->max('rank');

        foreach (EmployeeImportPlanner::REFERENCE_FIELDS as $field => $model) {
            $column = $field === 'job_level' ? 'code' : 'name';

            foreach ($newReference[$field] ?? [] as $name) {
                $attributes = $field === 'job_level'
                    ? ['code' => $name, 'name' => $name, 'rank' => ++$nextRank]
                    : ['name' => $name];
                $model::query()->create($attributes);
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
            $attributes = array_filter([
                'first_name' => $n['first_name'],
                'last_name' => $n['last_name'],
                'email' => $n['email'],
                'job_title' => $n['job_title'],
                'employment_type' => $n['employment_type'],
                'status' => $n['status'],
                'hire_date' => $n['hire_date'],
                'termination_date' => $n['termination_date'],
                'department_id' => $this->refId($referenceIds, 'department', $n['department']),
                'location_id' => $this->refId($referenceIds, 'location', $n['location']),
                'job_family_id' => $this->refId($referenceIds, 'job_family', $n['job_family']),
                'job_level_id' => $this->refId($referenceIds, 'job_level', $n['job_level']),
            ], fn ($v) => $v !== null); // empty cells never clear existing data

            $employee = $planner->existingEmployee((string) $n['employee_code']);

            if ($employee === null) {
                $employee = Employee::create([
                    'employee_code' => $n['employee_code'],
                    'source' => EmployeeSource::Import,
                    ...$attributes,
                ]);
            } else {
                $employee->fill($attributes);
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
     * Managers are set after all employees exist, so a manager can appear later in the file.
     *
     * @param  Collection<int, ImportRow>  $rows
     * @param  array<string, int>  $idsByCode
     */
    private function saveManagers(Collection $rows, array $idsByCode): void
    {
        // Group employees by their manager: one UPDATE per manager instead of one per employee.
        $byManager = [];
        foreach ($rows as $row) {
            $managerCode = $row->normalized['manager_code'] ?? null;
            $managerId = $managerCode === null ? null : ($idsByCode[mb_strtolower((string) $managerCode)] ?? null);
            if ($managerId === null || $row->employee_id === null || ! in_array($row->action, [RowAction::Create, RowAction::Update], true)) {
                continue;
            }
            $byManager[$managerId][] = $row->employee_id;
        }

        foreach ($byManager as $managerId => $employeeIds) {
            foreach (array_chunk($employeeIds, 1000) as $chunk) {
                Employee::withTrashed()->whereKey($chunk)->update(['manager_id' => $managerId]);
            }
        }
    }

    /**
     * New employees get their first salary record. A changed salary closes the
     * current record the day before and opens a new one: history is never overwritten.
     *
     * @param  Collection<int, ImportRow>  $rows
     */
    private function saveSalaries(Collection $rows, ImportBatch $batch): void
    {
        $now = now();
        $inserts = [];

        foreach ($rows as $row) {
            $n = $row->normalized;
            $isNew = $row->action === RowAction::Create;
            $changed = $row->action === RowAction::Update && isset($row->changes['base_salary']);

            if ($n['base_salary'] === null || $row->employee_id === null || (! $isNew && ! $changed)) {
                continue;
            }

            $from = CarbonImmutable::parse((string) $n['salary_effective_date']);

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
                'base_salary' => $n['base_salary'],
                'currency' => $n['currency'],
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
     * @param  array<string, array<string, int>>  $referenceIds
     */
    private function refId(array $referenceIds, string $field, mixed $name): ?int
    {
        return $name === null ? null : ($referenceIds[$field][mb_strtolower((string) $name)] ?? null);
    }
}
