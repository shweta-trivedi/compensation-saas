<?php

namespace App\Domain\Employees\Models;

use App\Domain\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An employee's performance rating for a period (e.g. "2026"), one per period.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $employee_id
 * @property string $period
 * @property string $rating
 * @property int|null $import_batch_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['employee_id', 'period', 'rating', 'import_batch_id'])]
class EmployeeRating extends Model
{
    use BelongsToTenant;

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
