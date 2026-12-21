<?php

namespace App\Domain\Compensation\Cycles;

use App\Domain\Compensation\CurrencyConverter;
use App\Domain\Compensation\Models\CycleParticipant;
use App\Domain\Compensation\Models\ReviewCycle;
use App\Domain\Compensation\PayStructure;
use App\Domain\Employees\EmployeeStatus;
use App\Domain\Employees\Models\Employee;
use App\Domain\Employees\Models\EmployeeRating;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Works out who is in a cycle and snapshots their pay, band, rating, manager and approvers.
 * Used for the draft preview (dry run), at launch and by "Refresh participants".
 *
 * Rows someone has already worked on are never changed; untouched rows are refreshed, and
 * untouched rows that are no longer in scope are removed.
 */
final class ParticipantSync
{
    /**
     * @return array{added: int, updated: int, removed: int, kept: int, eligible: int, ineligible: int, reasons: array<string, int>}
     */
    public function sync(ReviewCycle $cycle, bool $dryRun = false): array
    {
        $run = function () use ($cycle, $dryRun): array {
            if (! $dryRun) {
                ReviewCycle::query()->whereKey($cycle->id)->lockForUpdate()->first();
            }

            $rows = $this->snapshots($cycle);
            $existing = CycleParticipant::query()->where('review_cycle_id', $cycle->id)->get()->keyBy('employee_id');

            $result = ['added' => 0, 'updated' => 0, 'removed' => 0, 'kept' => 0, 'eligible' => 0, 'ineligible' => 0, 'reasons' => []];
            $inserts = [];
            $now = now();

            foreach ($rows as $employeeId => $row) {
                $current = $existing->get($employeeId);
                if ($current !== null && ! $current->isUntouched()) {
                    $result['kept']++;
                    $this->count($result, $current->eligible, $current->ineligible_reason);

                    continue;
                }

                $this->count($result, $row['eligible'], $row['ineligible_reason']);

                if ($current !== null) {
                    $result['updated']++;
                    if (! $dryRun) {
                        $current->update($row);
                    }

                    continue;
                }

                $result['added']++;
                $inserts[] = [
                    ...$row,
                    'tenant_id' => $cycle->tenant_id,
                    'review_cycle_id' => $cycle->id,
                    'employee_id' => $employeeId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            $gone = $existing->reject(fn (CycleParticipant $p) => isset($rows[$p->employee_id]));
            foreach ($gone as $participant) {
                if ($participant->isUntouched()) {
                    $result['removed']++;
                    if (! $dryRun) {
                        $participant->delete();
                    }
                } else {
                    $result['kept']++;
                    $this->count($result, $participant->eligible, $participant->ineligible_reason);
                }
            }

            if (! $dryRun) {
                foreach (array_chunk($inserts, 500) as $chunk) {
                    CycleParticipant::query()->insert($chunk);
                }
            }

            arsort($result['reasons']);

            return $result;
        };

        return $dryRun ? $run() : DB::transaction($run);
    }

    /**
     * @param  array{added: int, updated: int, removed: int, kept: int, eligible: int, ineligible: int, reasons: array<string, int>}  $result
     */
    private function count(array &$result, bool $eligible, ?string $reason): void
    {
        if ($eligible) {
            $result['eligible']++;

            return;
        }

        $result['ineligible']++;
        $reason ??= 'Not eligible';
        $result['reasons'][$reason] = ($result['reasons'][$reason] ?? 0) + 1;
    }

    /**
     * The snapshot for every employee in the cycle's scope, keyed by employee id.
     *
     * @return array<int, array<string, mixed>>
     */
    private function snapshots(ReviewCycle $cycle): array
    {
        $effective = CarbonImmutable::parse($cycle->effective_date);
        $converter = new CurrencyConverter($cycle->currency);
        $structure = new PayStructure($converter, $effective);
        $scale = new RatingScale;

        $busy = CycleParticipant::query()
            ->where('eligible', true)
            ->where('review_cycle_id', '!=', $cycle->id)
            ->whereHas('cycle', fn (Builder $q) => $q->where('status', CycleStatus::Open->value))
            ->pluck('employee_id')->flip();

        $ratings = $this->ratings($cycle);
        $rows = [];

        $this->scope($cycle)
            ->with(['currentCompensation', 'grade:id,code', 'location:id,country_code'])
            ->chunkById(500, function ($employees) use (&$rows, $cycle, $effective, $converter, $structure, $scale, $busy, $ratings): void {
                foreach ($employees as $employee) {
                    /** @var Employee $employee */
                    $pay = $employee->currentCompensation;
                    $position = $structure->positionOf($employee);
                    $band = $position->band;
                    $ratingText = $ratings[$employee->id] ?? null;

                    $reason = match (true) {
                        $employee->status !== EmployeeStatus::Active => 'Not active',
                        $cycle->eligibility_cutoff !== null && $employee->hire_date->greaterThan($cycle->eligibility_cutoff) => 'Hired after the cut-off',
                        $pay === null => 'No salary',
                        isset($busy[$employee->id]) => 'In another open cycle',
                        default => null,
                    };

                    $rows[$employee->id] = [
                        'eligible' => $reason === null,
                        'ineligible_reason' => $reason,
                        'manager_employee_id' => $employee->manager_id,
                        'approver_1_employee_id' => $employee->approver_1_id,
                        'approver_2_employee_id' => $employee->approver_2_id,
                        'approver_3_employee_id' => $employee->approver_3_id,
                        'grade_id' => $employee->grade_id,
                        'country_code' => $employee->country_code ?? $employee->location?->country_code,
                        'currency' => $pay?->currency,
                        'base_salary' => $pay?->base_salary,
                        'fx_rate' => $pay ? $converter->rateToCompany($pay->currency) : null,
                        'band_currency' => $band?->currency,
                        'band_min' => $band?->min_salary,
                        'band_mid' => $band?->mid_salary,
                        'band_max' => $band?->max_salary,
                        'compa_ratio' => $position->compaRatio,
                        'position' => $position->position,
                        'performance_rating_id' => $scale->match($ratingText)?->id,
                        'rating_text' => $ratingText !== null ? mb_substr($ratingText, 0, 100) : null,
                        'proration_factor' => $cycle->proration && $cycle->proration_start !== null
                            ? Proration::factor(CarbonImmutable::parse($employee->hire_date), CarbonImmutable::parse($cycle->proration_start), $effective)
                            : '1.0000',
                    ];
                }
            });

        return $rows;
    }

    /**
     * Employees the cycle's filters select. Terminated employees are never in scope.
     *
     * @return Builder<Employee>
     */
    public function scope(ReviewCycle $cycle): Builder
    {
        $filters = $cycle->filters;
        $countries = $filters['country_codes'] ?? [];

        return Employee::query()
            ->where('status', '!=', EmployeeStatus::Terminated->value)
            ->when($countries !== [], fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->whereIn('country_code', $countries)
                ->orWhere(fn (Builder $q) => $q->whereNull('country_code')
                    ->whereHas('location', fn (Builder $q) => $q->whereIn('country_code', $countries)))))
            ->when(($filters['grade_ids'] ?? []) !== [], fn (Builder $q) => $q->whereIn('grade_id', $filters['grade_ids'] ?? []))
            ->when(($filters['department_ids'] ?? []) !== [], fn (Builder $q) => $q->whereIn('department_id', $filters['department_ids'] ?? []))
            ->when(($filters['business_unit_ids'] ?? []) !== [], fn (Builder $q) => $q->whereIn('business_unit_id', $filters['business_unit_ids'] ?? []));
    }

    /**
     * Rating text per employee: the cycle's rating period, or each employee's latest rating.
     *
     * @return array<int, string>
     */
    private function ratings(ReviewCycle $cycle): array
    {
        $ratings = [];
        EmployeeRating::query()
            ->when($cycle->rating_period !== null, fn (Builder $q) => $q->where('period', $cycle->rating_period))
            ->orderBy('period')
            ->get(['employee_id', 'rating'])
            ->each(function (EmployeeRating $r) use (&$ratings): void {
                $ratings[$r->employee_id] = $r->rating; // later periods overwrite earlier ones
            });

        return $ratings;
    }
}
