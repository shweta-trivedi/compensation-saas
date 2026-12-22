<?php

namespace App\Domain\Compensation\Models;

use App\Domain\Compensation\Cycles\CycleStatus;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A salary review plan: who is in it, the merit grid and the budget.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 * @property CycleStatus $status
 * @property string $currency
 * @property CarbonImmutable $effective_date
 * @property string|null $rating_period
 * @property CarbonImmutable|null $eligibility_cutoff
 * @property array{country_codes?: list<string>, grade_ids?: list<int>, department_ids?: list<int>, business_unit_ids?: list<int>} $filters
 * @property bool $proration
 * @property CarbonImmutable|null $proration_start
 * @property bool $lump_sum_above_max
 * @property string $merit_budget_percent
 * @property string $promotion_budget_percent
 * @property bool $finance_approval
 * @property CarbonImmutable|null $launched_at
 * @property CarbonImmutable|null $closed_at
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'name', 'status', 'currency', 'effective_date', 'rating_period', 'eligibility_cutoff', 'filters',
    'proration', 'proration_start', 'lump_sum_above_max', 'merit_budget_percent', 'promotion_budget_percent',
    'finance_approval', 'launched_at', 'closed_at', 'created_by',
])]
class ReviewCycle extends Model
{
    use BelongsToTenant;

    protected $attributes = [
        'status' => 'draft',
        'filters' => '{}',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => CycleStatus::class,
            'effective_date' => 'date',
            'eligibility_cutoff' => 'date',
            'proration_start' => 'date',
            'filters' => 'array',
            'proration' => 'boolean',
            'lump_sum_above_max' => 'boolean',
            'finance_approval' => 'boolean',
            'merit_budget_percent' => 'decimal:3',
            'promotion_budget_percent' => 'decimal:3',
            'launched_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<MeritGridCell, $this>
     */
    public function gridCells(): HasMany
    {
        return $this->hasMany(MeritGridCell::class);
    }

    /**
     * @return HasMany<CycleParticipant, $this>
     */
    public function participants(): HasMany
    {
        return $this->hasMany(CycleParticipant::class);
    }

    /**
     * @return HasMany<CycleBudget, $this>
     */
    public function budgets(): HasMany
    {
        return $this->hasMany(CycleBudget::class);
    }

    /**
     * @return HasMany<CycleScenario, $this>
     */
    public function scenarios(): HasMany
    {
        return $this->hasMany(CycleScenario::class);
    }

    public function isDraft(): bool
    {
        return $this->status === CycleStatus::Draft;
    }

    public function isOpen(): bool
    {
        return $this->status === CycleStatus::Open;
    }

    public function isClosed(): bool
    {
        return $this->status === CycleStatus::Closed;
    }
}
