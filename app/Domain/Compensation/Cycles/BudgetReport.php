<?php

namespace App\Domain\Compensation\Cycles;

use App\Domain\Compensation\Models\CycleBudget;
use App\Domain\Compensation\Models\CycleParticipant;
use App\Domain\Compensation\Models\ReviewCycle;
use App\Domain\Employees\Models\Employee;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Budgets per manager for a cycle, in the company currency.
 *
 *   computed budget = Σ eligible direct reports' base (company currency) × pool %   (2 decimals)
 *   budget          = HR override, or the computed budget
 *   spent (merit)   = Σ (merit amount + lump sum) × rate
 *   spent (promo)   = Σ (promotion amount + market adjustment) × rate
 *   roll-up         = own + every manager below in the reporting tree
 */
final class BudgetReport
{
    /** @var array<int|string, array<string, mixed>> manager employee id (PHP turns numeric keys into ints) or "none" => row */
    private array $rows = [];

    /** @var list<string> */
    private array $order = [];

    private int $missingRates = 0;

    public function __construct(private readonly ReviewCycle $cycle)
    {
        $this->build();
    }

    private function build(): void
    {
        $zero = BigDecimal::zero();
        $own = [];

        CycleParticipant::query()
            ->where('review_cycle_id', $this->cycle->id)
            ->where('eligible', true)
            ->get(['manager_employee_id', 'base_salary', 'fx_rate', 'merit_amount', 'lump_sum_amount', 'promotion_amount', 'adjustment_amount'])
            ->each(function (CycleParticipant $p) use (&$own, $zero): void {
                $key = $p->manager_employee_id === null ? 'none' : (string) $p->manager_employee_id;
                $own[$key] ??= ['people' => 0, 'base' => $zero, 'merit_spent' => $zero, 'promotion_spent' => $zero];
                $own[$key]['people']++;

                if ($p->fx_rate === null) {
                    $this->missingRates++;

                    return;
                }

                $rate = BigDecimal::of($p->fx_rate);
                $amount = fn (?string ...$values): BigDecimal => array_reduce($values, fn (BigDecimal $sum, ?string $v) => $sum->plus($v ?? '0'), $zero)->multipliedBy($rate);

                $own[$key]['base'] = $own[$key]['base']->plus($amount($p->base_salary));
                $own[$key]['merit_spent'] = $own[$key]['merit_spent']->plus($amount($p->merit_amount, $p->lump_sum_amount));
                $own[$key]['promotion_spent'] = $own[$key]['promotion_spent']->plus($amount($p->promotion_amount, $p->adjustment_amount));
            });

        $overrides = [];
        CycleBudget::query()->where('review_cycle_id', $this->cycle->id)->get()
            ->each(function (CycleBudget $b) use (&$overrides): void {
                $overrides[($b->manager_employee_id ?? 'none').'|'.$b->pool] = BigDecimal::of($b->amount);
            });

        // Reporting tree of the whole company, to roll budgets up to senior managers.
        $parents = Employee::query()->pluck('manager_id', 'id')->all();
        $names = [];

        $keys = array_keys($own);
        foreach ($keys as $key) {
            if ($key === 'none') {
                continue;
            }
            $seen = [];
            for ($id = $parents[(int) $key] ?? null; $id !== null && ! isset($seen[$id]); $id = $parents[$id] ?? null) {
                $seen[$id] = true;
                $own[(string) $id] ??= ['people' => 0, 'base' => $zero, 'merit_spent' => $zero, 'promotion_spent' => $zero];
            }
        }

        $ids = array_map('intval', array_filter(array_keys($own), fn ($k) => $k !== 'none'));
        Employee::query()->whereIn('id', $ids)->get(['id', 'first_name', 'last_name', 'employee_code'])
            ->each(function (Employee $e) use (&$names): void {
                $names[$e->id] = $e->full_name.' ('.$e->employee_code.')';
            });

        foreach ($own as $key => $data) {
            $row = [
                'manager_id' => $key === 'none' ? null : (int) $key,
                'name' => $key === 'none' ? 'No manager (planned by HR)' : ($names[(int) $key] ?? 'Unknown manager'),
                'people' => $data['people'],
                'base' => $data['base'],
            ];
            foreach ([CycleBudget::MERIT => $this->cycle->merit_budget_percent, CycleBudget::PROMOTION => $this->cycle->promotion_budget_percent] as $pool => $percent) {
                $computed = $data['base']->multipliedBy($percent)->dividedBy(100, 2, RoundingMode::HalfUp);
                $override = $overrides[$key.'|'.$pool] ?? null;
                $row[$pool] = [
                    'computed' => $computed,
                    'budget' => $override ?? $computed,
                    'overridden' => $override !== null,
                    'spent' => $data[$pool.'_spent']->toScale(2, RoundingMode::HalfUp),
                ];
            }
            $this->rows[$key] = $row;
        }

        // Roll-ups: add each row's own numbers to itself and every ancestor that has a row.
        foreach ($this->rows as $key => $row) {
            $this->rows[$key]['rollup'] = ['people' => 0, 'merit_budget' => $zero, 'merit_spent' => $zero, 'promotion_budget' => $zero, 'promotion_spent' => $zero];
        }
        foreach ($this->rows as $key => $row) {
            $chain = [$key];
            if ($key !== 'none') {
                $seen = [];
                for ($id = $parents[(int) $key] ?? null; $id !== null && ! isset($seen[$id]); $id = $parents[$id] ?? null) {
                    $seen[$id] = true;
                    $chain[] = (string) $id;
                }
            }
            foreach ($chain as $target) {
                $r = &$this->rows[$target]['rollup'];
                $r['people'] += $row['people'];
                $r['merit_budget'] = $r['merit_budget']->plus($row['merit']['budget']);
                $r['merit_spent'] = $r['merit_spent']->plus($row['merit']['spent']);
                $r['promotion_budget'] = $r['promotion_budget']->plus($row['promotion']['budget']);
                $r['promotion_spent'] = $r['promotion_spent']->plus($row['promotion']['spent']);
                unset($r);
            }
        }

        // Tree order: top managers first, their teams below them.
        $children = [];
        foreach (array_keys($this->rows) as $key) {
            $parent = $key === 'none' ? null : ($parents[(int) $key] ?? null);
            $children[$parent !== null && isset($this->rows[(string) $parent]) ? (string) $parent : 'root'][] = (string) $key;
        }
        $visit = function (string $node, int $depth) use (&$visit, $children): void {
            $this->rows[$node]['depth'] = $depth;
            $this->order[] = $node;
            $kids = $children[$node] ?? [];
            usort($kids, fn ($a, $b) => strcmp((string) $this->rows[$a]['name'], (string) $this->rows[$b]['name']));
            foreach ($kids as $kid) {
                $visit($kid, $depth + 1);
            }
        };
        $roots = $children['root'] ?? [];
        usort($roots, fn ($a, $b) => ($a === 'none') <=> ($b === 'none') ?: strcmp((string) $this->rows[$a]['name'], (string) $this->rows[$b]['name']));
        foreach ($roots as $root) {
            $visit($root, 0);
        }
    }

    /**
     * Rows in tree order, with amounts as strings.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(): array
    {
        return array_map(fn (string $key) => $this->present($this->rows[$key]), $this->order);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function forManager(?int $managerEmployeeId): ?array
    {
        $row = $this->rows[$managerEmployeeId === null ? 'none' : (string) $managerEmployeeId] ?? null;

        return $row === null ? null : $this->present($row);
    }

    /**
     * Company totals.
     *
     * @return array<string, string|int>
     */
    public function totals(): array
    {
        $zero = BigDecimal::zero();
        $t = ['people' => 0, 'base' => $zero, 'merit_budget' => $zero, 'merit_spent' => $zero, 'promotion_budget' => $zero, 'promotion_spent' => $zero];
        foreach ($this->rows as $row) {
            $t['people'] += $row['people'];
            $t['base'] = $t['base']->plus($row['base']);
            $t['merit_budget'] = $t['merit_budget']->plus($row['merit']['budget']);
            $t['merit_spent'] = $t['merit_spent']->plus($row['merit']['spent']);
            $t['promotion_budget'] = $t['promotion_budget']->plus($row['promotion']['budget']);
            $t['promotion_spent'] = $t['promotion_spent']->plus($row['promotion']['spent']);
        }

        return array_map(fn ($v) => $v instanceof BigDecimal ? (string) $v->toScale(2, RoundingMode::HalfUp) : $v, $t);
    }

    public function missingRates(): int
    {
        return $this->missingRates;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function present(array $row): array
    {
        $string = function (mixed $v) use (&$string): mixed {
            if ($v instanceof BigDecimal) {
                return (string) $v->toScale(2, RoundingMode::HalfUp);
            }

            return is_array($v) ? array_map($string, $v) : $v;
        };

        return $string($row);
    }
}
