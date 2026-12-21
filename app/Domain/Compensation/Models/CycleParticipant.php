<?php

namespace App\Domain\Compensation\Models;

use App\Domain\Compensation\Cycles\ParticipantStatus;
use App\Domain\Employees\Models\Employee;
use App\Domain\Organization\Models\Grade;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An employee in a review cycle: the snapshot taken at launch plus the manager's recommendation.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $review_cycle_id
 * @property int $employee_id
 * @property bool $eligible
 * @property string|null $ineligible_reason
 * @property int|null $manager_employee_id
 * @property int|null $approver_1_employee_id
 * @property int|null $approver_2_employee_id
 * @property int|null $approver_3_employee_id
 * @property int|null $grade_id
 * @property string|null $country_code
 * @property string|null $currency
 * @property string|null $base_salary
 * @property string|null $fx_rate
 * @property string|null $band_currency
 * @property string|null $band_min
 * @property string|null $band_mid
 * @property string|null $band_max
 * @property string|null $compa_ratio
 * @property string|null $position
 * @property int|null $performance_rating_id
 * @property string|null $rating_text
 * @property string $proration_factor
 * @property string|null $merit_percent
 * @property string|null $merit_amount
 * @property string|null $lump_sum_amount
 * @property string|null $promotion_amount
 * @property int|null $new_grade_id
 * @property string|null $adjustment_amount
 * @property string|null $new_salary
 * @property string|null $comment
 * @property list<string> $flags
 * @property ParticipantStatus $status
 * @property list<array{kind: string, employee_id: int|null}> $approval_steps
 * @property int|null $step
 * @property CarbonImmutable|null $touched_at
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable|null $approved_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read ReviewCycle $cycle
 * @property-read Employee $employee
 * @property-read Employee|null $manager
 * @property-read Grade|null $grade
 * @property-read Grade|null $newGrade
 * @property-read PerformanceRating|null $rating
 */
#[Fillable([
    'review_cycle_id', 'employee_id', 'eligible', 'ineligible_reason',
    'manager_employee_id', 'approver_1_employee_id', 'approver_2_employee_id', 'approver_3_employee_id',
    'grade_id', 'country_code', 'currency', 'base_salary', 'fx_rate', 'band_currency', 'band_min', 'band_mid', 'band_max',
    'compa_ratio', 'position', 'performance_rating_id', 'rating_text', 'proration_factor',
    'merit_percent', 'merit_amount', 'lump_sum_amount', 'promotion_amount', 'new_grade_id', 'adjustment_amount',
    'new_salary', 'comment', 'flags', 'status', 'approval_steps', 'step', 'touched_at', 'submitted_at', 'approved_at',
])]
class CycleParticipant extends Model
{
    use BelongsToTenant;

    protected $table = 'review_cycle_participants';

    protected $attributes = [
        'flags' => '[]',
        'approval_steps' => '[]',
        'status' => 'not_started',
        'proration_factor' => '1',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'eligible' => 'boolean',
            'status' => ParticipantStatus::class,
            'flags' => 'array',
            'approval_steps' => 'array',
            'base_salary' => 'decimal:2',
            'fx_rate' => 'decimal:8',
            'band_min' => 'decimal:2',
            'band_mid' => 'decimal:2',
            'band_max' => 'decimal:2',
            'compa_ratio' => 'decimal:2',
            'proration_factor' => 'decimal:4',
            'merit_percent' => 'decimal:3',
            'merit_amount' => 'decimal:2',
            'lump_sum_amount' => 'decimal:2',
            'promotion_amount' => 'decimal:2',
            'adjustment_amount' => 'decimal:2',
            'new_salary' => 'decimal:2',
            'touched_at' => 'immutable_datetime',
            'submitted_at' => 'immutable_datetime',
            'approved_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<ReviewCycle, $this>
     */
    public function cycle(): BelongsTo
    {
        return $this->belongsTo(ReviewCycle::class, 'review_cycle_id');
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'manager_employee_id');
    }

    /**
     * @return BelongsTo<Grade, $this>
     */
    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    /**
     * @return BelongsTo<Grade, $this>
     */
    public function newGrade(): BelongsTo
    {
        return $this->belongsTo(Grade::class, 'new_grade_id');
    }

    /**
     * @return BelongsTo<PerformanceRating, $this>
     */
    public function rating(): BelongsTo
    {
        return $this->belongsTo(PerformanceRating::class, 'performance_rating_id');
    }

    /**
     * Untouched rows can still be refreshed or removed by "Refresh participants".
     */
    public function isUntouched(): bool
    {
        return $this->touched_at === null && $this->status === ParticipantStatus::NotStarted;
    }

    /**
     * Base salary converted to the company currency, or null without a salary or rate.
     */
    public function baseInCompanyCurrency(): ?string
    {
        if ($this->base_salary === null || $this->fx_rate === null) {
            return null;
        }

        return (string) BigDecimal::of($this->base_salary)->multipliedBy($this->fx_rate)->toScale(2, RoundingMode::HalfUp);
    }
}
