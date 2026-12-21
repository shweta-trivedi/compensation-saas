<?php

namespace App\Domain\Compensation;

use App\Domain\Compensation\Models\SalaryBand;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds a band version. If the same band (grade + country + job family) has a version
 * running on the new start date, that version is closed the day before.
 * A version that starts on or after the new date must be edited or deleted instead.
 */
final class SaveSalaryBand
{
    /**
     * @param  array{grade_id: int, country_code: string, job_family_id: int|null, currency: string, min_salary: string, mid_salary: string, max_salary: string, effective_from: string, created_by?: int|null}  $data
     *
     * @throws ValidationException
     */
    public function create(array $data): SalaryBand
    {
        self::checkAmounts($data['min_salary'], $data['mid_salary'], $data['max_salary']);

        return DB::transaction(function () use ($data): SalaryBand {
            $from = CarbonImmutable::parse($data['effective_from']);

            $sameBand = SalaryBand::query()
                ->where('grade_id', $data['grade_id'])
                ->where('country_code', $data['country_code'])
                ->when(
                    $data['job_family_id'] === null,
                    fn ($q) => $q->whereNull('job_family_id'),
                    fn ($q) => $q->where('job_family_id', $data['job_family_id']),
                )
                ->lockForUpdate();

            $later = (clone $sameBand)->where('effective_from', '>=', $from->toDateString())->orderBy('effective_from')->first();
            if ($later !== null) {
                throw ValidationException::withMessages([
                    'effective_from' => 'This band already has a version starting '.$later->effective_from->toDateString().'. Edit or delete that version, or choose a later date.',
                ]);
            }

            (clone $sameBand)
                ->where('effective_from', '<', $from->toDateString())
                ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $from->toDateString()))
                ->update(['effective_to' => $from->subDay()->toDateString()]);

            return SalaryBand::create([...$data, 'country_code' => strtoupper($data['country_code']), 'currency' => strtoupper($data['currency'])]);
        });
    }

    /**
     * @throws ValidationException
     */
    public static function checkAmounts(string $min, string $mid, string $max): void
    {
        [$min, $mid, $max] = [BigDecimal::of($min), BigDecimal::of($mid), BigDecimal::of($max)];

        if (! $min->isPositive()) {
            throw ValidationException::withMessages(['min_salary' => 'Minimum must be more than zero.']);
        }
        if ($mid->isLessThan($min) || $max->isLessThan($mid)) {
            throw ValidationException::withMessages(['mid_salary' => 'Amounts must be in order: minimum ≤ midpoint ≤ maximum.']);
        }
    }
}
