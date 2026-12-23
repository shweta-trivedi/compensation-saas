<?php

namespace App\Domain\Compensation;

use App\Domain\Compensation\Models\SalaryBand;
use App\Domain\Employees\Models\Employee;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * Finds each employee's salary band and works out compa-ratio, range penetration and
 * quartile. Bands and rates are loaded once, so it is cheap for a whole list of employees.
 *
 *   compa-ratio  = salary ÷ mid
 *   penetration  = (salary − min) ÷ (max − min) × 100
 *   position     = below range | Q1 [0–25%) | Q2 [25–50%) | Q3 [50–75%) | Q4 [75–100%] | above range
 */
final class PayStructure
{
    /** @var array<string, SalaryBand> "grade|country|family" (family 0 = any) => band */
    private array $bands = [];

    public function __construct(
        private readonly CurrencyConverter $converter,
        ?CarbonImmutable $on = null,
    ) {
        $on ??= CarbonImmutable::today();

        SalaryBand::query()->effectiveOn($on)->with(['grade', 'jobFamily'])->get()
            ->each(function (SalaryBand $band): void {
                $this->bands[$this->key($band->grade_id, $band->country_code, $band->job_family_id)] = $band;
            });
    }

    public static function forCompany(string $companyCurrency, ?CarbonImmutable $on = null): self
    {
        return new self(new CurrencyConverter($companyCurrency, $on), $on);
    }

    /**
     * Requires the employee's currentCompensation and location to be loaded (or loadable).
     */
    public function positionOf(Employee $employee): BandPosition
    {
        $pay = $employee->currentCompensation;
        if ($pay === null) {
            return BandPosition::missing('No salary');
        }

        $band = $this->bandFor($employee);
        if (is_string($band)) {
            return BandPosition::missing($band);
        }

        return $this->position((string) $pay->base_salary, $pay->currency, $band);
    }

    /**
     * @return SalaryBand|string the band, or the reason there is none
     */
    public function bandFor(Employee $employee): SalaryBand|string
    {
        if ($employee->grade_id === null) {
            return 'No grade';
        }

        $country = $employee->country_code ?? $employee->location?->country_code;
        if ($country === null) {
            return 'No country';
        }

        return $this->bands[$this->key($employee->grade_id, $country, $employee->job_family_id)]
            ?? $this->bands[$this->key($employee->grade_id, $country, null)]
            ?? 'No band for '.($employee->grade->code ?? 'this grade')." in {$country}";
    }

    /**
     * The band for a grade in a country, preferring the job family's own band.
     */
    public function bandForGrade(int $gradeId, string $country, ?int $familyId = null): ?SalaryBand
    {
        return ($familyId !== null ? ($this->bands[$this->key($gradeId, $country, $familyId)] ?? null) : null)
            ?? $this->bands[$this->key($gradeId, $country, null)]
            ?? null;
    }

    /**
     * Every grade that has a band in the country: the job family's own band where there is one,
     * otherwise the any-family band.
     *
     * @return array<int, SalaryBand> grade id => band
     */
    public function bandsInCountry(string $country, ?int $familyId = null): array
    {
        $country = strtoupper($country);
        $found = [];
        foreach ($this->bands as $band) {
            if (strtoupper($band->country_code) !== $country) {
                continue;
            }
            $own = $familyId !== null && $band->job_family_id === $familyId;
            if ($own || ($band->job_family_id === null && ! isset($found[$band->grade_id]))) {
                $found[$band->grade_id] = $band;
            }
        }

        return $found;
    }

    public function converter(): CurrencyConverter
    {
        return $this->converter;
    }

    public function position(string $salary, string $currency, SalaryBand $band): BandPosition
    {
        $converted = $this->converter->convert($salary, $currency, $band->currency);
        if ($converted === null) {
            $missing = $this->converter->missingRateFor($currency, $band->currency);

            return new BandPosition(band: $band, reason: "No exchange rate for {$missing}");
        }

        $value = BigDecimal::of($converted);
        $min = BigDecimal::of($band->min_salary);
        $mid = BigDecimal::of($band->mid_salary);
        $max = BigDecimal::of($band->max_salary);

        $compaRatio = $value->dividedBy($mid, 2, RoundingMode::HalfUp);

        $width = $max->minus($min);
        $penetration = $width->isZero()
            ? ($value->isLessThan($min) ? BigDecimal::zero() : BigDecimal::of(100))
            : $value->minus($min)->multipliedBy(100)->dividedBy($width, 1, RoundingMode::HalfUp);

        // Decide the quartile on the exact value, not the rounded one.
        $exact = $width->isZero() ? null : $value->minus($min)->multipliedBy(100)->dividedBy($width, 10, RoundingMode::Down);

        $position = match (true) {
            $value->isLessThan($min) => BandPosition::BELOW,
            $value->isGreaterThan($max) => BandPosition::ABOVE,
            $exact === null, $exact->isGreaterThanOrEqualTo(75) => 'q4',
            $exact->isGreaterThanOrEqualTo(50) => 'q3',
            $exact->isGreaterThanOrEqualTo(25) => 'q2',
            default => 'q1',
        };

        return new BandPosition(
            band: $band,
            salaryInBandCurrency: $converted,
            compaRatio: (string) $compaRatio,
            penetration: (string) $penetration,
            position: $position,
        );
    }

    private function key(int $gradeId, string $country, ?int $familyId): string
    {
        return $gradeId.'|'.strtoupper($country).'|'.($familyId ?? 0);
    }
}
