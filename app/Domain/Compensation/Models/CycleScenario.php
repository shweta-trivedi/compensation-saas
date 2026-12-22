<?php

namespace App\Domain\Compensation\Models;

use App\Domain\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A "what if" budget scenario of a review cycle. See ScenarioSimulator for the settings.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $review_cycle_id
 * @property string $name
 * @property array<string, mixed> $settings
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read ReviewCycle $cycle
 */
#[Fillable(['review_cycle_id', 'name', 'settings', 'created_by'])]
class CycleScenario extends Model
{
    use BelongsToTenant;

    protected $table = 'review_cycle_scenarios';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['settings' => 'array'];
    }

    /**
     * @return BelongsTo<ReviewCycle, $this>
     */
    public function cycle(): BelongsTo
    {
        return $this->belongsTo(ReviewCycle::class, 'review_cycle_id');
    }
}
