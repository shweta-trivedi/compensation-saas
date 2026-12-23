<?php

namespace App\Domain\Compensation;

use App\Domain\Employees\EmployeeStatus;
use App\Domain\Employees\Models\Employee;
use App\Domain\Organization\Models\Grade;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;

/**
 * The career ladder for one employee: every grade with a band in their country (their job
 * family's band where there is one), the band's min–mid–max, and who else is paid in each grade.
 * Every amount is converted into one currency, normally the employee's salary currency.
 *
 * Only the company's own bands and salaries are used; there is no market data here.
 *
 * Other people's pay: with $showPeople each colleague is listed (initials and salary). Without
 * it, a grade shows only a median, and only when at least MIN_PEERS people share it, so no single
 * salary can be read from the chart.
 */
final class CareerLadder
{
    public const MIN_PEERS = 3;

    public function __construct(private readonly PayStructure $structure) {}

    /**
     * @param  string|null  $salary  the employee's salary, in $currency
     * @return array<string, mixed>
     */
    public function for(Employee $employee, string $currency, ?string $salary, bool $showPeople): array
    {
        $country = $employee->country_code ?? $employee->location?->country_code;
        $result = [
            'currency' => $currency,
            'salary' => $salary,
            'grade_id' => $employee->grade_id,
            'country' => $country,
            'show_people' => $showPeople,
            'min_peers' => self::MIN_PEERS,
            'rows' => [],
            'reason' => null,
        ];

        if ($country === null) {
            return ['reason' => 'No country, so no salary bands apply.'] + $result;
        }

        $bands = $this->structure->bandsInCountry($country, $employee->job_family_id);
        if ($bands === []) {
            return ['reason' => "No salary bands for {$country} yet."] + $result;
        }

        $peers = $this->peers($employee, $country, array_keys($bands), $currency);
        $converter = $this->structure->converter();
        $rows = [];

        foreach (Grade::query()->whereIn('id', array_keys($bands))->orderBy('rank')->orderBy('code')->get() as $grade) {
            $band = $bands[$grade->id];
            $range = array_map(fn (string $v) => $converter->convert($v, $band->currency, $currency), [
                $band->min_salary, $band->mid_salary, $band->max_salary,
            ]);
            if (in_array(null, $range, true)) {
                continue; // no exchange rate for this band
            }

            $people = array_values(array_filter(
                $peers,
                fn (array $p) => $p['grade_id'] === $grade->id && ($band->job_family_id === null || $p['family'] === $band->job_family_id),
            ));
            usort($people, fn (array $a, array $b) => BigDecimal::of($a['salary'])->compareTo($b['salary']));
            $count = count($people);

            $rows[] = [
                'grade_id' => $grade->id,
                'code' => $grade->code,
                'name' => $grade->name,
                'min' => $range[0],
                'mid' => $range[1],
                'max' => $range[2],
                'peer_count' => $count,
                'peer_median' => $count > 0 && ($showPeople || $count >= self::MIN_PEERS)
                    ? $this->median(array_column($people, 'salary'))
                    : null,
                'peers' => $showPeople
                    ? array_map(fn (array $p) => ['initials' => $p['initials'], 'salary' => $p['salary']], $people)
                    : [],
            ];
        }

        return ['rows' => $rows] + $result;
    }

    /**
     * Current colleagues in the same country and in one of the grades, with their salary converted.
     *
     * @param  list<int>  $gradeIds
     * @return list<array{grade_id: int, family: int|null, initials: string, salary: string}>
     */
    private function peers(Employee $employee, string $country, array $gradeIds, string $currency): array
    {
        $converter = $this->structure->converter();

        return array_values(Employee::query()
            ->whereKeyNot($employee->id)
            ->whereIn('grade_id', $gradeIds)
            ->whereIn('status', [EmployeeStatus::Active->value, EmployeeStatus::OnLeave->value])
            ->where(fn (Builder $q) => $q
                ->where('country_code', strtoupper($country))
                ->orWhere(fn (Builder $q) => $q->whereNull('country_code')
                    ->whereHas('location', fn (Builder $q) => $q->where('country_code', strtoupper($country)))))
            ->with('currentCompensation')
            ->get(['id', 'first_name', 'last_name', 'grade_id', 'job_family_id', 'country_code', 'location_id'])
            ->map(function (Employee $p) use ($converter, $currency) {
                $pay = $p->currentCompensation;
                $salary = $pay === null ? null : $converter->convert((string) $pay->base_salary, $pay->currency, $currency);

                return $salary === null || $p->grade_id === null ? null : [
                    'grade_id' => $p->grade_id,
                    'family' => $p->job_family_id,
                    'initials' => mb_strtoupper(mb_substr($p->first_name, 0, 1).mb_substr($p->last_name, 0, 1)),
                    'salary' => $salary,
                ];
            })
            ->filter()
            ->all());
    }

    /**
     * @param  list<string>  $values  sorted
     */
    private function median(array $values): string
    {
        $n = count($values);
        $middle = intdiv($n, 2);

        $median = $n % 2 === 1
            ? BigDecimal::of($values[$middle])
            : BigDecimal::of($values[$middle - 1])->plus($values[$middle])->dividedBy(2, 2, RoundingMode::HalfUp);

        return (string) $median->toScale(2, RoundingMode::HalfUp);
    }
}
