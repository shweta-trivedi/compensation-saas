<?php

namespace App\Domain\Employees\Models;

use App\Domain\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An annual allowance or other fixed pay element (e.g. "Transport Allowance"),
 * effective-dated like base salary. Periods of the same name never overlap.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $employee_id
 * @property string $name
 * @property string $amount annual amount as an exact decimal string
 * @property string $currency
 * @property CarbonImmutable $effective_from
 * @property CarbonImmutable|null $effective_to null = current
 * @property int|null $import_batch_id
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['employee_id', 'name', 'amount', 'currency', 'effective_from', 'effective_to', 'import_batch_id', 'created_by'])]
class EmployeePayComponent extends Model
{
    use BelongsToTenant;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
