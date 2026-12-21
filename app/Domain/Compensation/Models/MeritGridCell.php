<?php

namespace App\Domain\Compensation\Models;

use App\Domain\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One cell of a cycle's merit grid: rating × band position → guideline % and allowed range.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $review_cycle_id
 * @property int $performance_rating_id
 * @property string $position
 * @property string $guideline_percent
 * @property string $min_percent
 * @property string $max_percent
 */
#[Fillable(['review_cycle_id', 'performance_rating_id', 'position', 'guideline_percent', 'min_percent', 'max_percent'])]
class MeritGridCell extends Model
{
    use BelongsToTenant;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'guideline_percent' => 'decimal:3',
            'min_percent' => 'decimal:3',
            'max_percent' => 'decimal:3',
        ];
    }
}
