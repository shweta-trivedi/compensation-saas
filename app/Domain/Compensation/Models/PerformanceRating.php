<?php

namespace App\Domain\Compensation\Models;

use App\Domain\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One step of the company's performance rating scale (sort_order 1 = best). Imported rating
 * text matches the label or one of the aliases.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $label
 * @property int $sort_order
 * @property list<string> $aliases
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['label', 'sort_order', 'aliases'])]
class PerformanceRating extends Model
{
    use BelongsToTenant;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['aliases' => 'array'];
    }
}
