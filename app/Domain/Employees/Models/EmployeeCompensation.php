<?php

namespace App\Domain\Employees\Models;

use App\Domain\Employees\CompensationReason;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One period of an employee's base salary. Records are never overwritten:
 * a change closes the current record (effective_to) and opens a new one.
 * The database forbids overlapping periods for the same employee.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $employee_id
 * @property CarbonImmutable $effective_from
 * @property CarbonImmutable|null $effective_to null = current
 * @property string $base_salary annual amount as an exact decimal string, e.g. "85000.00"
 * @property string $currency
 * @property string|null $variable_target_percent target variable pay / bonus as % of base, e.g. "10.00"
 * @property CompensationReason $reason
 * @property int|null $import_batch_id
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Employee $employee
 * @property-read User|null $creator
 */
#[Fillable(['employee_id', 'effective_from', 'effective_to', 'base_salary', 'currency', 'variable_target_percent', 'reason', 'import_batch_id', 'created_by'])]
class EmployeeCompensation extends Model
{
    use BelongsToTenant;

    protected $table = 'employee_compensations';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'effective_to' => 'date',
            'base_salary' => 'decimal:2',
            'variable_target_percent' => 'decimal:2',
            'reason' => CompensationReason::class,
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
