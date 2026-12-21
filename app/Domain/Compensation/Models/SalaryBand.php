<?php

namespace App\Domain\Compensation\Models;

use App\Domain\Organization\Models\Grade;
use App\Domain\Organization\Models\JobFamily;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The annual base-salary range for a grade in a country (optionally for one job family),
 * versioned by effective date. Versions of the same band never overlap.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $grade_id
 * @property string $country_code
 * @property int|null $job_family_id
 * @property string $currency
 * @property string $min_salary
 * @property string $mid_salary
 * @property string $max_salary
 * @property CarbonImmutable $effective_from
 * @property CarbonImmutable|null $effective_to
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Grade $grade
 * @property-read JobFamily|null $jobFamily
 */
#[Fillable(['grade_id', 'country_code', 'job_family_id', 'currency', 'min_salary', 'mid_salary', 'max_salary', 'effective_from', 'effective_to', 'created_by'])]
class SalaryBand extends Model
{
    use BelongsToTenant;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'min_salary' => 'decimal:2',
            'mid_salary' => 'decimal:2',
            'max_salary' => 'decimal:2',
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }

    /**
     * Versions in effect on the given day.
     *
     * @param  Builder<SalaryBand>  $query
     */
    public function scopeEffectiveOn(Builder $query, CarbonImmutable $date): void
    {
        $query->where('effective_from', '<=', $date->toDateString())
            ->where(fn (Builder $q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $date->toDateString()));
    }

    /**
     * @return BelongsTo<Grade, $this>
     */
    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    /**
     * @return BelongsTo<JobFamily, $this>
     */
    public function jobFamily(): BelongsTo
    {
        return $this->belongsTo(JobFamily::class);
    }
}
