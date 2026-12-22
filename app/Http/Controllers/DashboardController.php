<?php

namespace App\Http\Controllers;

use App\Domain\Compensation\Cycles\BudgetReport;
use App\Domain\Compensation\Cycles\CycleStatus;
use App\Domain\Compensation\Cycles\ParticipantStatus;
use App\Domain\Compensation\Cycles\WorksheetAccess;
use App\Domain\Compensation\Models\CycleParticipant;
use App\Domain\Compensation\Models\PerformanceRating;
use App\Domain\Compensation\Models\ReviewCycle;
use App\Domain\Compensation\Models\SalaryBand;
use App\Domain\Compensation\PayStructure;
use App\Domain\Employees\EmployeeStatus;
use App\Domain\Employees\Models\Employee;
use App\Domain\Organization\Models\Grade;
use App\Domain\Tenancy\TenantContext;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The home page: what needs doing, how setup is going, and how pay sits against the bands.
 * Each block is shown only to people allowed to see it.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, TenantContext $context): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $tenant = $context->get();

        return Inertia::render('Dashboard', [
            'firstName' => trim(explode(' ', $user->name)[0]),
            'company' => $tenant?->name,
            'currency' => $tenant?->default_currency,
            'tasks' => $tenant ? $this->tasks($user) : [],
            'setup' => $tenant && $user->can('cycles.manage') ? $this->setup() : null,
            'people' => $tenant && $user->can('employees.view') ? $this->people() : null,
            'pay' => $tenant && $user->can('salaries.view') ? $this->pay($tenant->default_currency) : null,
            'cycles' => $tenant && ($user->can('cycles.manage') || $user->can('budgets.view')) ? $this->cycles() : [],
        ]);
    }

    /**
     * Open-cycle work waiting for this person.
     *
     * @return list<array{kind: string, cycle_id: int, cycle: string, count: int}>
     */
    private function tasks(User $user): array
    {
        $tasks = [];
        foreach (ReviewCycle::query()->where('status', CycleStatus::Open->value)->get() as $cycle) {
            $access = new WorksheetAccess($user, $cycle);
            if (in_array('team', $access->views(), true)) {
                $todo = $access->query('team')
                    ->whereIn('review_cycle_participants.status', [ParticipantStatus::NotStarted->value, ParticipantStatus::Draft->value])
                    ->count();
                if ($todo > 0) {
                    $tasks[] = ['kind' => 'plan', 'cycle_id' => $cycle->id, 'cycle' => $cycle->name, 'count' => $todo];
                }
            }
            $waiting = $access->query('approvals')->count();
            if ($waiting > 0 && ($access->me !== null || $access->hr || $access->finance)) {
                $tasks[] = ['kind' => 'approve', 'cycle_id' => $cycle->id, 'cycle' => $cycle->name, 'count' => $waiting];
            }
        }

        return $tasks;
    }

    /**
     * Getting a company ready for its first review cycle.
     *
     * @return list<array{key: string, done: bool, count: int}>
     */
    private function setup(): array
    {
        $employees = Employee::query()->count();
        $grades = Grade::query()->count();
        $bands = SalaryBand::query()->count();
        $ratings = PerformanceRating::query()->count();
        $cycles = ReviewCycle::query()->count();
        $launched = ReviewCycle::query()->where('status', '!=', CycleStatus::Draft->value)->count();

        return [
            ['key' => 'employees', 'done' => $employees > 0, 'count' => $employees],
            ['key' => 'grades', 'done' => $grades > 0, 'count' => $grades],
            ['key' => 'bands', 'done' => $bands > 0, 'count' => $bands],
            ['key' => 'ratings', 'done' => $ratings > 0, 'count' => $ratings],
            ['key' => 'cycle', 'done' => $cycles > 0, 'count' => $cycles],
            ['key' => 'launch', 'done' => $launched > 0, 'count' => $launched],
        ];
    }

    /**
     * @return array<string, int>
     */
    private function people(): array
    {
        $active = Employee::query()->where('status', EmployeeStatus::Active->value);

        return [
            'active' => (clone $active)->count(),
            'onLeave' => Employee::query()->where('status', EmployeeStatus::OnLeave->value)->count(),
            'newHires' => (clone $active)->where('hire_date', '>=', now()->subDays(90)->toDateString())->count(),
            'departments' => (int) Employee::query()->whereNotNull('department_id')->distinct()->count('department_id'),
        ];
    }

    /**
     * Compa-ratio summary and band-position distribution of active employees.
     *
     * @return array<string, mixed>
     */
    private function pay(string $currency): array
    {
        $structure = PayStructure::forCompany($currency);
        $positions = array_fill_keys(['below', 'q1', 'q2', 'q3', 'q4', 'above'], 0);
        $sum = BigDecimal::zero();
        $withBand = 0;
        $noBand = 0;

        Employee::query()->where('status', EmployeeStatus::Active->value)
            ->with(['currentCompensation', 'grade:id,code', 'location:id,country_code'])
            ->chunkById(500, function ($employees) use ($structure, &$positions, &$sum, &$withBand, &$noBand): void {
                foreach ($employees as $employee) {
                    /** @var Employee $employee */
                    if ($employee->currentCompensation === null) {
                        continue;
                    }
                    $p = $structure->positionOf($employee);
                    if ($p->compaRatio === null || $p->position === null) {
                        $noBand++;

                        continue;
                    }
                    $positions[$p->position]++;
                    $sum = $sum->plus($p->compaRatio);
                    $withBand++;
                }
            });

        return [
            'inBands' => $withBand,
            'noBand' => $noBand,
            'averageCompaRatio' => $withBand > 0 ? (string) $sum->dividedBy($withBand, 2, RoundingMode::HalfUp) : null,
            'positions' => $positions,
        ];
    }

    /**
     * Progress and budget of open cycles.
     *
     * @return list<array<string, mixed>>
     */
    private function cycles(): array
    {
        return array_values(ReviewCycle::query()->where('status', CycleStatus::Open->value)->orderBy('effective_date')->get()
            ->map(function (ReviewCycle $cycle) {
                $counts = CycleParticipant::query()->where('review_cycle_id', $cycle->id)->where('eligible', true)
                    ->select('status', DB::raw('count(*) as total'))->groupBy('status')
                    ->pluck('total', 'status')->map(fn ($v) => (int) $v)->all();
                $totals = (new BudgetReport($cycle))->totals();

                return [
                    'id' => $cycle->id,
                    'name' => $cycle->name,
                    'effective_date' => $cycle->effective_date->toDateString(),
                    'currency' => $cycle->currency,
                    'counts' => [
                        'not_started' => $counts['not_started'] ?? 0,
                        'draft' => $counts['draft'] ?? 0,
                        'submitted' => $counts['submitted'] ?? 0,
                        'approved' => $counts['approved'] ?? 0,
                    ],
                    'merit_budget' => $totals['merit_budget'],
                    'merit_spent' => $totals['merit_spent'],
                ];
            })->all());
    }
}
