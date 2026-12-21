<?php

namespace App\Domain\Compensation\Models;

use App\Domain\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * HR's override of a manager's budget for one pool (company currency). Without a row the
 * budget is worked out from the pool %.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $review_cycle_id
 * @property int|null $manager_employee_id null = participants without a manager
 * @property string $pool merit | promotion
 * @property string $amount
 */
#[Fillable(['review_cycle_id', 'manager_employee_id', 'pool', 'amount'])]
class CycleBudget extends Model
{
    use BelongsToTenant;

    public const MERIT = 'merit';

    public const PROMOTION = 'promotion';

    protected $table = 'review_cycle_budgets';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }
}
