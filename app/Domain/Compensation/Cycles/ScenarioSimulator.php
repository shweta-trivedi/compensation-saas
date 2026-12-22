<?php

namespace App\Domain\Compensation\Cycles;

use App\Domain\Compensation\Models\CycleParticipant;
use App\Domain\Compensation\Models\PerformanceRating;
use App\Domain\Compensation\Models\ReviewCycle;
use App\Domain\Organization\Models\Department;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Budget scenarios (spec P2 Part D, C-10): what a pay round would cost under different rules,
 * worked out from the cycle's eligible participants with the worksheet's own rules.
 *
 * Settings:
 *   merit_mode        flat       merit_percent for everyone
 *                     by_rating  by_rating[rating id] => %, others 0
 *                     grid       the cycle's merit grid guideline × grid_factor
 *   promotion_mode    none
 *                     planned    the promotion and adjustment amounts managers have entered
 *                     model      promotion_rate % of people promoted with a promotion_increase % raise,
 *                                best rating first, then lowest compa-ratio, then employee
 *
 * Per person (salary currency), as in Recommender:
 *   merit %    = flat / by-rating % × proration factor, or the (already prorated) grid guideline × factor
 *   merit      = base × merit % ÷ 100
 *   lump sum   = merit above (band max − base), when the cycle pays the excess as a lump sum
 *   new salary = base + merit − lump sum + promotion (+ adjustment when "planned")
 * Totals are in the company currency (× the participant's rate); people without a rate are counted
 * apart. Compa-ratio after = compa-ratio × new salary ÷ base.
 */
final class ScenarioSimulator
{
    public const MERIT_MODES = ['flat', 'by_rating', 'grid'];

    public const PROMOTION_MODES = ['none', 'planned', 'model'];

    /** @var list<CycleParticipant> */
    private array $people;

    /** @var array<int, int> rating id => sort order (1 = best) */
    private array $ratingOrder;

    /** @var array<int, string> */
    private array $departments;

    /** @var array<int, string> participant id => current band max in salary currency ('' = none) */
    private array $maxes = [];

    private readonly Recommender $recommender;

    /** @var array{merit: string, promotion: string} */
    private array $budget;

    public function __construct(private readonly ReviewCycle $cycle)
    {
        $this->recommender = new Recommender($cycle);
        $this->people = array_values(CycleParticipant::query()
            ->where('review_cycle_id', $cycle->id)
            ->where('eligible', true)
            ->with('employee:id,department_id,job_family_id')
            ->orderBy('id')
            ->get()
            ->all());
        $this->ratingOrder = PerformanceRating::query()->pluck('sort_order', 'id')->map(fn ($v) => (int) $v)->all();
        $this->departments = Department::query()->pluck('name', 'id')->all();

        $totals = (new BudgetReport($cycle))->totals();
        $this->budget = ['merit' => (string) $totals['merit_budget'], 'promotion' => (string) $totals['promotion_budget']];
    }

    /**
     * What managers have entered so far.
     *
     * @return array<string, mixed>
     */
    public function current(): array
    {
        return $this->summarise(function (CycleParticipant $p): array {
            $merit = BigDecimal::of($p->merit_amount ?? '0');
            $lump = BigDecimal::of($p->lump_sum_amount ?? '0');
            $promotion = BigDecimal::of($p->promotion_amount ?? '0')->plus($p->adjustment_amount ?? '0');

            return [$merit, $lump, $promotion, $p->new_grade_id !== null || $promotion->isPositive()];
        });
    }

    /**
     * @param  array<string, mixed>  $settings  validated scenario settings
     * @return array<string, mixed>
     */
    public function run(array $settings): array
    {
        $promoted = ($settings['promotion_mode'] ?? 'none') === 'model' ? $this->pickPromotions($settings) : [];
        $grid = $this->recommender->grid();

        return $this->summarise(function (CycleParticipant $p) use ($settings, $promoted, $grid): array {
            $base = BigDecimal::of($p->base_salary ?? '0');
            $factor = BigDecimal::of($p->proration_factor);

            $percent = match ($settings['merit_mode'] ?? 'flat') {
                'by_rating' => BigDecimal::of((string) (($settings['by_rating'] ?? [])[(string) $p->performance_rating_id] ?? '0'))->multipliedBy($factor),
                'grid' => ($g = $grid->guidelineFor($p)) === null
                    ? BigDecimal::zero()
                    : BigDecimal::of($g['guideline'])->multipliedBy((string) ($settings['grid_factor'] ?? '1')),
                default => BigDecimal::of((string) ($settings['merit_percent'] ?? '0'))->multipliedBy($factor),
            };
            $merit = $base->multipliedBy($percent)->dividedBy(100, 2, RoundingMode::HalfUp);

            $lump = BigDecimal::zero();
            $max = $this->maxFor($p);
            if ($this->cycle->lump_sum_above_max && $max !== null) {
                $room = BigDecimal::max(BigDecimal::zero(), $max->minus($base));
                if ($merit->isGreaterThan($room)) {
                    $lump = $merit->minus($room);
                }
            }

            $promotion = BigDecimal::zero();
            $isPromoted = false;
            if (($settings['promotion_mode'] ?? 'none') === 'planned') {
                $promotion = BigDecimal::of($p->promotion_amount ?? '0')->plus($p->adjustment_amount ?? '0');
                $isPromoted = $p->new_grade_id !== null;
            } elseif (isset($promoted[$p->id])) {
                $promotion = $base->multipliedBy((string) ($settings['promotion_increase'] ?? '0'))->dividedBy(100, 2, RoundingMode::HalfUp);
                $isPromoted = true;
            }

            return [$merit, $lump, $promotion, $isPromoted];
        });
    }

    /**
     * Who the "model" promotes: the top promotion_rate % by rating, then lowest compa-ratio.
     *
     * @param  array<string, mixed>  $settings
     * @return array<int, true> participant id => true
     */
    public function pickPromotions(array $settings): array
    {
        $pool = array_values(array_filter($this->people, fn (CycleParticipant $p) => BigDecimal::of($p->base_salary ?? '0')->isPositive()));
        $count = (int) BigDecimal::of(count($pool))
            ->multipliedBy((string) ($settings['promotion_rate'] ?? '0'))
            ->dividedBy(100, 0, RoundingMode::HalfUp)
            ->toInt();
        if ($count <= 0) {
            return [];
        }

        usort($pool, function (CycleParticipant $a, CycleParticipant $b): int {
            $ra = $this->ratingOrder[$a->performance_rating_id ?? 0] ?? PHP_INT_MAX;
            $rb = $this->ratingOrder[$b->performance_rating_id ?? 0] ?? PHP_INT_MAX;
            if ($ra !== $rb) {
                return $ra <=> $rb;
            }
            $ca = $a->compa_ratio === null ? PHP_FLOAT_MAX : (float) $a->compa_ratio;
            $cb = $b->compa_ratio === null ? PHP_FLOAT_MAX : (float) $b->compa_ratio;

            return $ca <=> $cb ?: $a->id <=> $b->id;
        });

        $picked = [];
        foreach (array_slice($pool, 0, $count) as $p) {
            $picked[$p->id] = true;
        }

        return $picked;
    }

    /**
     * Add up the people. $amounts gives [merit incl. lump sum, lump sum, promotion, promoted?]
     * in the salary currency.
     *
     * @param  callable(CycleParticipant): array{BigDecimal, BigDecimal, BigDecimal, bool}  $amounts
     * @return array<string, mixed>
     */
    private function summarise(callable $amounts): array
    {
        $zero = BigDecimal::zero();
        $t = ['payroll' => $zero, 'merit' => $zero, 'lump_sum' => $zero, 'promotion' => $zero];
        $people = 0;
        $missing = 0;
        $promoted = 0;
        $aboveMax = 0;
        $compa = ['count' => 0, 'before' => $zero, 'after' => $zero];
        $departments = [];

        foreach ($this->people as $p) {
            $people++;
            [$merit, $lump, $promotion, $isPromoted] = $amounts($p);
            if ($isPromoted) {
                $promoted++;
            }

            $base = BigDecimal::of($p->base_salary ?? '0');
            $new = $base->plus($merit)->minus($lump)->plus($promotion);

            $max = $this->maxFor($p);
            if (! $isPromoted && $max !== null && $new->isGreaterThan($max)) {
                $aboveMax++;
            }
            if ($p->compa_ratio !== null && $base->isPositive()) {
                $compa['count']++;
                $compa['before'] = $compa['before']->plus($p->compa_ratio);
                $compa['after'] = $compa['after']->plus(BigDecimal::of($p->compa_ratio)->multipliedBy($new)->dividedBy($base, 6, RoundingMode::HalfUp));
            }

            if ($p->fx_rate === null) {
                $missing++;

                continue;
            }
            $rate = BigDecimal::of($p->fx_rate);
            $t['payroll'] = $t['payroll']->plus($base->multipliedBy($rate));
            $t['merit'] = $t['merit']->plus($merit->multipliedBy($rate));
            $t['lump_sum'] = $t['lump_sum']->plus($lump->multipliedBy($rate));
            $t['promotion'] = $t['promotion']->plus($promotion->multipliedBy($rate));

            $dept = $p->employee->department_id;
            $key = $dept === null ? 'none' : (string) $dept;
            $departments[$key] ??= ['name' => $dept === null ? 'No department' : ($this->departments[$dept] ?? 'Unknown'), 'people' => 0, 'payroll' => $zero, 'cost' => $zero];
            $departments[$key]['people']++;
            $departments[$key]['payroll'] = $departments[$key]['payroll']->plus($base->multipliedBy($rate));
            $departments[$key]['cost'] = $departments[$key]['cost']->plus($merit->plus($promotion)->multipliedBy($rate));
        }

        $money = fn (BigDecimal $v): string => (string) $v->toScale(2, RoundingMode::HalfUp);
        $percentOf = fn (BigDecimal $part, BigDecimal $whole): ?string => $whole->isZero()
            ? null
            : (string) $part->multipliedBy(100)->dividedBy($whole, 2, RoundingMode::HalfUp);

        $total = $t['merit']->plus($t['promotion']);
        $recurring = $total->minus($t['lump_sum']);
        $budget = BigDecimal::of($this->budget['merit'])->plus($this->budget['promotion']);

        $depts = array_map(fn (array $d) => [
            'name' => $d['name'],
            'people' => $d['people'],
            'payroll' => $money($d['payroll']),
            'cost' => $money($d['cost']),
            'percent' => $percentOf($d['cost'], $d['payroll']),
        ], array_values($departments));
        usort($depts, fn ($a, $b) => BigDecimal::of($b['cost'])->compareTo($a['cost']) ?: strcmp($a['name'], $b['name']));

        return [
            'people' => $people,
            'missing_rates' => $missing,
            'payroll' => $money($t['payroll']),
            'merit' => $money($t['merit']),
            'lump_sum' => $money($t['lump_sum']),
            'promotion' => $money($t['promotion']),
            'total' => $money($total),
            'total_percent' => $percentOf($total, $t['payroll']),
            'payroll_after' => $money($t['payroll']->plus($recurring)),
            'budget' => [
                'merit' => $this->budget['merit'],
                'promotion' => $this->budget['promotion'],
                'total' => $money($budget),
                'difference' => $money($budget->minus($total)),
            ],
            'promoted' => $promoted,
            'above_max' => $aboveMax,
            'compa_before' => $compa['count'] === 0 ? null : (string) $compa['before']->dividedBy($compa['count'], 2, RoundingMode::HalfUp),
            'compa_after' => $compa['count'] === 0 ? null : (string) $compa['after']->dividedBy($compa['count'], 2, RoundingMode::HalfUp),
            'departments' => $depts,
        ];
    }

    private function maxFor(CycleParticipant $p): ?BigDecimal
    {
        if (! array_key_exists($p->id, $this->maxes)) {
            $max = $this->recommender->bandMax($p, $p->grade_id);
            $this->maxes[$p->id] = $max === null ? '' : (string) $max;
        }

        return $this->maxes[$p->id] === '' ? null : BigDecimal::of($this->maxes[$p->id]);
    }
}
