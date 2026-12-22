<?php

namespace App\Http\Controllers\Compensation;

use App\Domain\Compensation\Cycles\BudgetReport;
use App\Domain\Compensation\Cycles\CloseCycle;
use App\Domain\Compensation\Cycles\CycleStatus;
use App\Domain\Compensation\Cycles\MeritGrid;
use App\Domain\Compensation\Cycles\ParticipantSync;
use App\Domain\Compensation\Cycles\RatingScale;
use App\Domain\Compensation\Cycles\ScenarioSimulator;
use App\Domain\Compensation\Models\CycleBudget;
use App\Domain\Compensation\Models\CycleEvent;
use App\Domain\Compensation\Models\CycleParticipant;
use App\Domain\Compensation\Models\CycleScenario;
use App\Domain\Compensation\Models\MeritGridCell;
use App\Domain\Compensation\Models\PerformanceRating;
use App\Domain\Compensation\Models\ReviewCycle;
use App\Domain\Employees\Models\Employee;
use App\Domain\Employees\Models\EmployeeRating;
use App\Domain\Organization\Models\BusinessUnit;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Grade;
use App\Domain\Tenancy\Countries;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Compensation → Review cycles: set up a salary review (settings, merit grid, participants,
 * budget) and launch it.
 */
class ReviewCycleController extends Controller
{
    private const TABS = ['settings', 'grid', 'participants', 'budget', 'scenarios', 'history'];

    public function __construct(private readonly TenantContext $context) {}

    public function index(): Response
    {
        $counts = CycleParticipant::query()
            ->select('review_cycle_id', DB::raw('count(*) filter (where eligible) as eligible'))
            ->groupBy('review_cycle_id')
            ->pluck('eligible', 'review_cycle_id');

        return Inertia::render('compensation/cycles/Index', [
            'cycles' => ReviewCycle::query()->orderByDesc('effective_date')->orderByDesc('id')->get()
                ->map(fn (ReviewCycle $c) => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'status' => $c->status->value,
                    'effective_date' => $c->effective_date->toDateString(),
                    'eligible' => (int) ($counts[$c->id] ?? 0),
                ]),
            'ratingCount' => PerformanceRating::query()->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'effective_date' => ['required', 'date_format:Y-m-d'],
        ]);
        $effective = CarbonImmutable::parse($data['effective_date']);

        $cycle = ReviewCycle::create([
            'name' => trim($data['name']),
            'currency' => $this->tenant()->default_currency,
            'effective_date' => $effective->toDateString(),
            'rating_period' => EmployeeRating::query()->max('period'),
            'eligibility_cutoff' => $effective->subMonths(3)->toDateString(),
            'proration_start' => $effective->subYear()->toDateString(),
            'filters' => [],
            'created_by' => $request->user()?->id,
        ]);
        $this->log($cycle, 'created', ['name' => $cycle->name]);

        return to_route('cycles.show', $cycle);
    }

    public function show(Request $request, ReviewCycle $cycle): Response
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? (string) $request->query('tab') : 'settings';
        $scale = new RatingScale;

        $props = [
            'cycle' => $this->present($cycle),
            'tab' => $tab,
            'ratings' => $scale->all()->map(fn (PerformanceRating $r) => ['id' => $r->id, 'label' => $r->label])->values(),
            'summary' => $this->summary($cycle),
        ];

        if ($tab === 'settings') {
            $used = Employee::query()->whereNotNull('country_code')->distinct()->orderBy('country_code')->pluck('country_code')->all();
            $props['options'] = [
                'countries' => array_map(fn (string $code) => ['value' => $code, 'label' => (Countries::all()[$code]['name'] ?? $code)." ({$code})"], $used),
                'grades' => Grade::query()->orderBy('rank')->get(['id', 'code as name']),
                'departments' => Department::query()->orderBy('name')->get(['id', 'name']),
                'businessUnits' => BusinessUnit::query()->orderBy('name')->get(['id', 'name']),
                'ratingPeriods' => EmployeeRating::query()->distinct()->orderByDesc('period')->pluck('period'),
            ];
        }

        if ($tab === 'grid') {
            $props['grid'] = MeritGridCell::query()->where('review_cycle_id', $cycle->id)->get()
                ->mapWithKeys(fn (MeritGridCell $c) => [$c->performance_rating_id.'|'.$c->position => [
                    'guideline' => $this->trim($c->guideline_percent),
                    'min' => $this->trim($c->min_percent),
                    'max' => $this->trim($c->max_percent),
                ]]);
        }

        if ($tab === 'participants') {
            $props['participants'] = $this->participants($request, $cycle);
            $props['filters'] = [
                'show' => (string) $request->query('show', 'eligible'),
                'search' => (string) $request->query('search', ''),
            ];
        }

        if ($tab === 'budget') {
            $report = new BudgetReport($cycle);
            $props['budget'] = [
                'rows' => $report->rows(),
                'totals' => $report->totals(),
                'missingRates' => $report->missingRates(),
            ];
        }

        if ($tab === 'scenarios') {
            $simulator = new ScenarioSimulator($cycle);
            $props['simulation'] = [
                'current' => $simulator->current(),
                'scenarios' => $cycle->scenarios()->orderBy('id')->get()
                    ->map(fn (CycleScenario $s) => [
                        'id' => $s->id,
                        'name' => $s->name,
                        'settings' => $s->settings,
                        'result' => $simulator->run($s->settings),
                    ]),
                'max' => ScenarioController::MAX_SCENARIOS,
                'gridSpread' => ScenarioController::GRID_SPREAD,
            ];
        }

        if ($tab === 'history') {
            $props['events'] = CycleEvent::query()->where('review_cycle_id', $cycle->id)->whereNull('participant_id')
                ->with('user:id,name')->latest('id')->limit(100)->get()
                ->map(fn (CycleEvent $e) => [
                    'id' => $e->id,
                    'action' => $e->action,
                    'details' => $e->details,
                    'user' => $e->user?->name,
                    'at' => $e->created_at->toIso8601String(),
                ]);
        }

        return Inertia::render('compensation/cycles/Show', $props);
    }

    public function update(Request $request, ReviewCycle $cycle): RedirectResponse
    {
        $this->ensureNotClosed($cycle);
        $tenantId = $this->tenant()->id;

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'effective_date' => ['required', 'date_format:Y-m-d'],
            'rating_period' => ['nullable', 'string', 'max:50'],
            'eligibility_cutoff' => ['nullable', 'date_format:Y-m-d'],
            'proration' => ['boolean'],
            'proration_start' => ['nullable', 'required_if_accepted:proration', 'date_format:Y-m-d', 'before:effective_date'],
            'lump_sum_above_max' => ['boolean'],
            'finance_approval' => ['boolean'],
            'merit_budget_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'promotion_budget_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'filters' => ['array'],
            'filters.country_codes' => ['array'],
            'filters.country_codes.*' => ['string', 'regex:/^[A-Z]{2}$/'],
            'filters.grade_ids' => ['array'],
            'filters.grade_ids.*' => ['integer', Rule::exists('grades', 'id')->where('tenant_id', $tenantId)],
            'filters.department_ids' => ['array'],
            'filters.department_ids.*' => ['integer', Rule::exists('departments', 'id')->where('tenant_id', $tenantId)],
            'filters.business_unit_ids' => ['array'],
            'filters.business_unit_ids.*' => ['integer', Rule::exists('business_units', 'id')->where('tenant_id', $tenantId)],
        ]);

        // Who is in the cycle and when it takes effect are fixed once it is launched,
        // except through "Refresh participants".
        $filters = [];
        foreach (['country_codes', 'grade_ids', 'department_ids', 'business_unit_ids'] as $key) {
            $values = array_values(array_unique($data['filters'][$key] ?? []));
            if ($values !== []) {
                $filters[$key] = str_ends_with($key, '_ids') ? array_map('intval', $values) : $values;
            }
        }

        $before = $cycle->only(['name', 'effective_date', 'merit_budget_percent', 'promotion_budget_percent']);
        $cycle->update([
            'name' => trim($data['name']),
            'effective_date' => $data['effective_date'],
            'rating_period' => $data['rating_period'] ?? null,
            'eligibility_cutoff' => $data['eligibility_cutoff'] ?? null,
            'proration' => (bool) ($data['proration'] ?? false),
            'proration_start' => ($data['proration'] ?? false) ? $data['proration_start'] : ($data['proration_start'] ?? null),
            'lump_sum_above_max' => (bool) ($data['lump_sum_above_max'] ?? false),
            'finance_approval' => (bool) ($data['finance_approval'] ?? false),
            'merit_budget_percent' => (string) $data['merit_budget_percent'],
            'promotion_budget_percent' => (string) $data['promotion_budget_percent'],
            'filters' => $filters,
        ]);
        $this->log($cycle, 'settings', ['before' => $before]);

        Inertia::flash('toast', ['type' => 'success', 'message' => $cycle->isOpen()
            ? 'Settings saved. Use “Refresh participants” to apply eligibility changes.'
            : 'Settings saved.']);

        return back();
    }

    public function saveGrid(Request $request, ReviewCycle $cycle): RedirectResponse
    {
        $this->ensureNotClosed($cycle);
        $data = $request->validate([
            'cells' => ['present', 'array'],
            'cells.*.rating_id' => ['required', 'integer', Rule::exists('performance_ratings', 'id')->where('tenant_id', $this->tenant()->id)],
            'cells.*.position' => ['required', Rule::in(MeritGrid::POSITIONS)],
            'cells.*.guideline' => ['required', 'numeric', 'min:0', 'max:100'],
            'cells.*.min' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'cells.*.max' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        $rows = [];
        $errors = [];
        foreach ($data['cells'] as $i => $cell) {
            $guideline = BigDecimal::of((string) $cell['guideline']);
            $min = BigDecimal::of((string) ($cell['min'] ?? $cell['guideline']));
            $max = BigDecimal::of((string) ($cell['max'] ?? $cell['guideline']));
            if ($min->isGreaterThan($guideline) || $guideline->isGreaterThan($max)) {
                $errors["cells.{$i}"] = 'Min must be ≤ guideline ≤ max.';
            }
            $rows[$cell['rating_id'].'|'.$cell['position']] = [
                'performance_rating_id' => (int) $cell['rating_id'],
                'position' => (string) $cell['position'],
                'guideline_percent' => (string) $guideline,
                'min_percent' => (string) $min,
                'max_percent' => (string) $max,
            ];
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($cycle, $rows): void {
            MeritGridCell::query()->where('review_cycle_id', $cycle->id)->delete();
            foreach ($rows as $row) {
                MeritGridCell::create([...$row, 'review_cycle_id' => $cycle->id]);
            }
        });
        $this->log($cycle, 'grid', ['cells' => count($rows)]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Merit grid saved.']);

        return back();
    }

    public function launch(Request $request, ReviewCycle $cycle, ParticipantSync $sync): RedirectResponse
    {
        abort_unless($cycle->isDraft(), 422, 'Only a draft cycle can be launched.');

        if ((new MeritGrid($cycle))->isEmpty()) {
            throw ValidationException::withMessages(['launch' => 'Fill in the merit grid before launching.']);
        }

        $result = DB::transaction(function () use ($cycle, $sync): array {
            $result = $sync->sync($cycle);
            $cycle->update(['status' => CycleStatus::Open, 'launched_at' => now()]);

            return $result;
        });
        $this->log($cycle, 'launched', $result);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Cycle launched with {$result['eligible']} eligible employees."]);

        return to_route('cycles.show', ['cycle' => $cycle, 'tab' => 'participants']);
    }

    public function refresh(ReviewCycle $cycle, ParticipantSync $sync): RedirectResponse
    {
        abort_unless($cycle->isOpen(), 422, 'Only an open cycle can be refreshed.');

        $result = $sync->sync($cycle);
        $this->log($cycle, 'refreshed', $result);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Participants refreshed: {$result['added']} added, {$result['updated']} updated, {$result['removed']} removed, {$result['kept']} kept (already worked on)."]);

        return back();
    }

    public function close(Request $request, ReviewCycle $cycle, CloseCycle $closer): RedirectResponse
    {
        $result = $closer->close($cycle, $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Cycle closed. {$result['applied']} salary changes written, {$result['promotions']} grade changes."]);

        return back();
    }

    public function saveBudget(Request $request, ReviewCycle $cycle): RedirectResponse
    {
        $this->ensureNotClosed($cycle);
        $data = $request->validate([
            'manager_id' => ['nullable', 'integer', Rule::exists('employees', 'id')->where('tenant_id', $this->tenant()->id)],
            'pool' => ['required', Rule::in([CycleBudget::MERIT, CycleBudget::PROMOTION])],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
        ]);

        $managerId = isset($data['manager_id']) ? (int) $data['manager_id'] : null;
        $query = CycleBudget::query()->where('review_cycle_id', $cycle->id)->where('pool', $data['pool'])
            ->when($managerId === null, fn (Builder $q) => $q->whereNull('manager_employee_id'), fn (Builder $q) => $q->where('manager_employee_id', $managerId));

        if (($data['amount'] ?? null) === null) {
            $query->delete();
        } else {
            $amount = (string) BigDecimal::of((string) $data['amount'])->toScale(2, RoundingMode::HalfUp);
            $existing = $query->first();
            $existing
                ? $existing->update(['amount' => $amount])
                : CycleBudget::create(['review_cycle_id' => $cycle->id, 'manager_employee_id' => $managerId, 'pool' => $data['pool'], 'amount' => $amount]);
        }
        $this->log($cycle, 'budget', ['manager_id' => $managerId, 'pool' => $data['pool'], 'amount' => $data['amount'] ?? null]);

        return back();
    }

    public function destroy(ReviewCycle $cycle): RedirectResponse
    {
        abort_unless($cycle->isDraft(), 422, 'Only a draft cycle can be deleted.');
        $cycle->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Draft cycle deleted.']);

        return to_route('cycles.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function present(ReviewCycle $cycle): array
    {
        return [
            'id' => $cycle->id,
            'name' => $cycle->name,
            'status' => $cycle->status->value,
            'currency' => $cycle->currency,
            'effective_date' => $cycle->effective_date->toDateString(),
            'rating_period' => $cycle->rating_period,
            'eligibility_cutoff' => $cycle->eligibility_cutoff?->toDateString(),
            'filters' => [
                'country_codes' => $cycle->filters['country_codes'] ?? [],
                'grade_ids' => $cycle->filters['grade_ids'] ?? [],
                'department_ids' => $cycle->filters['department_ids'] ?? [],
                'business_unit_ids' => $cycle->filters['business_unit_ids'] ?? [],
            ],
            'proration' => $cycle->proration,
            'proration_start' => $cycle->proration_start?->toDateString(),
            'lump_sum_above_max' => $cycle->lump_sum_above_max,
            'finance_approval' => $cycle->finance_approval,
            'merit_budget_percent' => $this->trim($cycle->merit_budget_percent),
            'promotion_budget_percent' => $this->trim($cycle->promotion_budget_percent),
            'launched_at' => $cycle->launched_at?->toIso8601String(),
        ];
    }

    /**
     * Who is in the cycle: a dry run while in draft, the saved participants afterwards.
     *
     * @return array<string, mixed>
     */
    private function summary(ReviewCycle $cycle): array
    {
        if ($cycle->isDraft()) {
            $result = app(ParticipantSync::class)->sync($cycle, dryRun: true);

            return ['eligible' => $result['eligible'], 'ineligible' => $result['ineligible'], 'reasons' => $result['reasons'], 'preview' => true];
        }

        $reasons = CycleParticipant::query()->where('review_cycle_id', $cycle->id)->where('eligible', false)
            ->select('ineligible_reason', DB::raw('count(*) as total'))->groupBy('ineligible_reason')->orderByDesc('total')
            ->pluck('total', 'ineligible_reason')->map(fn ($v) => (int) $v)->all();

        return [
            'eligible' => CycleParticipant::query()->where('review_cycle_id', $cycle->id)->where('eligible', true)->count(),
            'ineligible' => array_sum($reasons),
            'reasons' => $reasons,
            'preview' => false,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function participants(Request $request, ReviewCycle $cycle): ?array
    {
        if ($cycle->isDraft()) {
            return null;
        }

        $show = (string) $request->query('show', 'eligible');
        $search = trim((string) $request->query('search', ''));
        $grid = new MeritGrid($cycle);

        return CycleParticipant::query()
            ->where('review_cycle_id', $cycle->id)
            ->when($show === 'eligible', fn (Builder $q) => $q->where('eligible', true))
            ->when($show === 'ineligible', fn (Builder $q) => $q->where('eligible', false))
            ->when($search !== '', fn (Builder $q) => $q->whereHas('employee', fn (Builder $q) => $q
                ->where(DB::raw("lower(first_name || ' ' || last_name)"), 'like', '%'.mb_strtolower($search).'%')
                ->orWhere('employee_code', 'ilike', $search.'%')))
            ->with(['employee:id,employee_code,first_name,last_name,job_title', 'manager:id,first_name,last_name', 'grade:id,code', 'rating:id,label'])
            ->join('employees', 'employees.id', '=', 'review_cycle_participants.employee_id')
            ->orderBy('employees.first_name')->orderBy('employees.last_name')
            ->select('review_cycle_participants.*')
            ->paginate(50)->withQueryString()
            ->through(function (CycleParticipant $p) use ($grid) {
                return [
                    'id' => $p->id,
                    'employee_id' => $p->employee_id,
                    'name' => $p->employee->full_name,
                    'code' => $p->employee->employee_code,
                    'job_title' => $p->employee->job_title,
                    'manager' => $p->manager?->full_name,
                    'grade' => $p->grade?->code,
                    'country' => $p->country_code,
                    'eligible' => $p->eligible,
                    'reason' => $p->ineligible_reason,
                    'salary' => $p->base_salary,
                    'currency' => $p->currency,
                    'compa_ratio' => $p->compa_ratio,
                    'position' => $p->position,
                    'rating' => $p->rating?->label,
                    'rating_text' => $p->rating_text,
                    'proration' => $p->proration_factor,
                    'guideline' => $grid->guidelineFor($p),
                    'status' => $p->status->value,
                ];
            })
            ->toArray();
    }

    private function ensureNotClosed(ReviewCycle $cycle): void
    {
        abort_if($cycle->isClosed(), 422, 'This cycle is closed.');
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function log(ReviewCycle $cycle, string $action, array $details = []): void
    {
        CycleEvent::create([
            'review_cycle_id' => $cycle->id,
            'user_id' => request()->user()?->id,
            'action' => $action,
            'details' => $details,
        ]);
    }

    private function trim(string $number): string
    {
        return str_contains($number, '.') ? rtrim(rtrim($number, '0'), '.') : $number;
    }

    private function tenant(): Tenant
    {
        $tenant = $this->context->get();
        abort_if($tenant === null, 403);

        return $tenant;
    }
}
