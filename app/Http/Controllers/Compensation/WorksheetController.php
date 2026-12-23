<?php

namespace App\Http\Controllers\Compensation;

use App\Domain\Compensation\CareerLadder;
use App\Domain\Compensation\Cycles\BudgetReport;
use App\Domain\Compensation\Cycles\CycleStatus;
use App\Domain\Compensation\Cycles\MeritGrid;
use App\Domain\Compensation\Cycles\ParticipantStatus;
use App\Domain\Compensation\Cycles\Recommender;
use App\Domain\Compensation\Cycles\Workflow;
use App\Domain\Compensation\Cycles\WorksheetAccess;
use App\Domain\Compensation\Cycles\WorksheetSpreadsheet;
use App\Domain\Compensation\Models\CycleEvent;
use App\Domain\Compensation\Models\CycleParticipant;
use App\Domain\Compensation\Models\ReviewCycle;
use App\Domain\Compensation\PayStructure;
use App\Domain\Employees\Models\Employee;
use App\Domain\Organization\Models\Grade;
use App\Http\Controllers\Controller;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Compensation → Worksheet: managers enter increases, approvers approve, HR oversees (C-07 – C-09).
 */
class WorksheetController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        $user = $this->user($request);
        $cycles = ReviewCycle::query()->where('status', CycleStatus::Open->value)->orderByDesc('effective_date')->get()
            ->map(function (ReviewCycle $cycle) use ($user) {
                $access = new WorksheetAccess($user, $cycle);
                $counts = [];
                foreach ($access->views() as $view) {
                    $counts[$view] = $access->query($view)->count();
                }

                return ['id' => $cycle->id, 'name' => $cycle->name, 'effective_date' => $cycle->effective_date->toDateString(), 'counts' => $counts];
            })
            ->filter(fn (array $c) => array_sum($c['counts']) > 0)
            ->values();

        if ($cycles->count() === 1) {
            return to_route('worksheet.show', $cycles->first()['id']);
        }

        return Inertia::render('compensation/WorksheetIndex', [
            'cycles' => $cycles,
            'linked' => WorksheetAccess::employeeFor($user) !== null,
        ]);
    }

    public function show(Request $request, ReviewCycle $cycle): Response
    {
        abort_if($cycle->isDraft(), 404);
        $access = new WorksheetAccess($this->user($request), $cycle);
        $views = $access->views();
        $view = in_array($request->query('view'), $views, true) ? (string) $request->query('view') : ($views[0] ?? 'approvals');
        $status = (string) $request->query('status', '');
        $search = trim((string) $request->query('search', ''));

        $workflow = new Workflow($access);
        $recommender = $workflow->recommender();
        $grid = $recommender->grid();

        $rows = $this->filtered($access->query($view), $status, $search)
            ->with(['employee:id,employee_code,first_name,last_name,job_title,job_family_id', 'grade:id,code', 'newGrade:id,code', 'rating:id,label', 'manager:id,first_name,last_name'])
            ->join('employees', 'employees.id', '=', 'review_cycle_participants.employee_id')
            ->orderBy('employees.first_name')->orderBy('employees.last_name')
            ->select('review_cycle_participants.*')
            ->paginate(50)->withQueryString();

        $names = $this->stepNames($rows->getCollection());

        $report = new BudgetReport($cycle);
        $budget = match ($view) {
            'team' => $report->forManager($access->me?->id),
            'all' => ['totals' => $report->totals()],
            default => null,
        };

        $statusCounts = $access->query($view)->select('review_cycle_participants.status', DB::raw('count(*) as total'))->groupBy('review_cycle_participants.status')
            ->pluck('total', 'status')->map(fn ($v) => (int) $v);

        return Inertia::render('compensation/Worksheet', [
            'cycle' => [
                'id' => $cycle->id,
                'name' => $cycle->name,
                'status' => $cycle->status->value,
                'effective_date' => $cycle->effective_date->toDateString(),
                'currency' => $cycle->currency,
                'lump_sum_above_max' => $cycle->lump_sum_above_max,
            ],
            'view' => $view,
            'views' => $views,
            'filters' => ['status' => $status, 'search' => $search],
            'statusCounts' => $statusCounts,
            'me' => $access->me ? ['id' => $access->me->id, 'name' => $access->me->full_name] : null,
            'canManage' => $access->manage,
            'budget' => $budget,
            'rows' => $rows->through(fn (CycleParticipant $p) => $this->present($p, $access, $recommender, $grid, $names)),
            'grades' => Grade::query()->orderBy('rank')->get(['id', 'code']),
            'flagLabels' => Recommender::flagLabels(),
            'history' => Inertia::optional(fn () => $this->history($request, $access)),
            'ladder' => Inertia::optional(fn () => $this->ladder($request, $access)),
        ]);
    }

    public function save(Request $request, ReviewCycle $cycle, CycleParticipant $participant): RedirectResponse
    {
        abort_unless($participant->review_cycle_id === $cycle->id, 404);
        $access = new WorksheetAccess($this->user($request), $cycle);
        $data = $request->validate([
            'merit_percent' => ['nullable'],
            'merit_amount' => ['nullable'],
            'promotion_amount' => ['nullable'],
            'new_grade_id' => ['nullable', 'integer'],
            'adjustment_amount' => ['nullable'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);

        $participant->load('employee');
        (new Workflow($access))->save($participant, $data);

        return back();
    }

    public function submit(Request $request, ReviewCycle $cycle): RedirectResponse
    {
        $access = new WorksheetAccess($this->user($request), $cycle);
        $result = (new Workflow($access))->submit($this->selected($request, $access));

        $message = "{$result['submitted']} submitted for approval.";
        if ($result['need_comment'] !== []) {
            $message .= ' '.count($result['need_comment']).' need a comment first (they break a policy check).';
        }
        Inertia::flash('toast', ['type' => $result['need_comment'] === [] ? 'success' : 'warning', 'message' => $message]);

        return back();
    }

    public function approve(Request $request, ReviewCycle $cycle): RedirectResponse
    {
        $access = new WorksheetAccess($this->user($request), $cycle);
        $count = (new Workflow($access))->approve($this->selected($request, $access));

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$count} approved."]);

        return back();
    }

    public function sendBack(Request $request, ReviewCycle $cycle): RedirectResponse
    {
        $access = new WorksheetAccess($this->user($request), $cycle);
        $comment = (string) $request->validate(['comment' => ['required', 'string', 'max:2000']])['comment'];
        $count = (new Workflow($access))->sendBack($this->selected($request, $access), $comment);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$count} sent back to the manager."]);

        return back();
    }

    public function export(Request $request, ReviewCycle $cycle): BinaryFileResponse
    {
        abort_if($cycle->isDraft(), 404);
        $access = new WorksheetAccess($this->user($request), $cycle);
        $view = in_array($request->query('view'), $access->views(), true) ? (string) $request->query('view') : 'team';

        $rows = $this->filtered($access->query($view), (string) $request->query('status', ''), trim((string) $request->query('search', '')))
            ->with(['employee', 'manager', 'grade', 'newGrade', 'rating'])
            ->orderBy('id')->get();

        $tmp = tempnam(sys_get_temp_dir(), 'ws').'.xlsx';
        WorksheetSpreadsheet::write($tmp, $rows, new MeritGrid($cycle));

        return response()->download($tmp, str($cycle->name)->slug().'-worksheet.xlsx')->deleteFileAfterSend();
    }

    public function upload(Request $request, ReviewCycle $cycle): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:5120', 'mimes:xlsx,csv,txt']], [
            'file.mimes' => 'Please upload the downloaded worksheet (.xlsx) or a CSV.',
        ]);
        $file = $request->file('file');
        abort_if($file === null || is_array($file), 422);

        $access = new WorksheetAccess($this->user($request), $cycle);
        $type = strtolower($file->getClientOriginalExtension()) === 'xlsx' ? 'xlsx' : 'csv';
        $count = WorksheetSpreadsheet::read((string) $file->getRealPath(), $type, new Workflow($access), $access);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$count} rows updated from the file."]);

        return back();
    }

    /**
     * @param  array<int, string>  $names  approver employee id => name
     * @return array<string, mixed>
     */
    private function present(CycleParticipant $p, WorksheetAccess $access, Recommender $recommender, MeritGrid $grid, array $names): array
    {
        $base = BigDecimal::of($p->base_salary ?? '0');
        $new = $p->new_salary !== null ? BigDecimal::of($p->new_salary) : null;
        $step = $access->currentStep($p);

        return [
            'id' => $p->id,
            'name' => $p->employee->full_name,
            'code' => $p->employee->employee_code,
            'job_title' => $p->employee->job_title,
            'manager' => $p->manager?->full_name,
            'grade_id' => $p->grade_id,
            'grade' => $p->grade?->code,
            'country' => $p->country_code,
            'currency' => $p->currency,
            'salary' => $p->base_salary,
            'compa_ratio' => $p->compa_ratio,
            'position' => $p->position,
            'band_max' => ($max = $recommender->bandMax($p, $p->grade_id)) !== null ? (string) $max->toScale(2) : null,
            'rating' => $p->rating->label ?? ($p->rating_text !== null ? "“{$p->rating_text}”?" : null),
            'guideline' => $grid->guidelineFor($p),
            'proration' => $p->proration_factor,
            'merit_percent' => $p->merit_percent !== null ? rtrim(rtrim($p->merit_percent, '0'), '.') : null,
            'merit_amount' => $p->merit_amount,
            'lump_sum_amount' => $p->lump_sum_amount,
            'promotion_amount' => $p->promotion_amount,
            'new_grade_id' => $p->new_grade_id,
            'adjustment_amount' => $p->adjustment_amount,
            'new_salary' => $p->new_salary,
            'increase_percent' => $new !== null && $base->isPositive()
                ? (string) $new->minus($base)->multipliedBy(100)->dividedBy($base, 2, RoundingMode::HalfUp)
                : null,
            'flags' => $p->flags,
            'needs_comment' => Recommender::needsComment($p),
            'comment' => $p->comment,
            'status' => $p->status->value,
            'waiting_for' => $step === null ? null : match ($step['kind']) {
                WorksheetAccess::STEP_APPROVER => $names[$step['employee_id']] ?? 'Approver',
                WorksheetAccess::STEP_FINANCE => 'Finance',
                default => 'HR',
            },
            'can' => [
                'edit' => $access->canEdit($p),
                'submit' => $access->canSubmit($p),
                'approve' => $access->canAct($p),
                'send_back' => $access->canSendBack($p),
            ],
        ];
    }

    /**
     * @param  Builder<CycleParticipant>  $query
     * @return Builder<CycleParticipant>
     */
    private function filtered(Builder $query, string $status, string $search): Builder
    {
        return $query
            ->when(ParticipantStatus::tryFrom($status) !== null, fn (Builder $q) => $q->where('review_cycle_participants.status', $status))
            ->when($status === 'flagged', fn (Builder $q) => $q->whereRaw('jsonb_array_length(review_cycle_participants.flags) > 0'))
            ->when($search !== '', fn (Builder $q) => $q->whereHas('employee', fn (Builder $q) => $q
                ->whereRaw("lower(first_name || ' ' || last_name) like ?", ['%'.mb_strtolower($search).'%'])
                ->orWhere('employee_code', 'ilike', $search.'%')));
    }

    /**
     * Rows chosen in the worksheet: ids, or every row of the view.
     *
     * @return Collection<int, CycleParticipant>
     */
    private function selected(Request $request, WorksheetAccess $access): Collection
    {
        abort_unless($access->cycle->isOpen(), 422, 'This cycle is not open.');
        $data = $request->validate([
            'ids' => ['nullable', 'array', 'max:5000'],
            'ids.*' => ['integer'],
            'view' => ['nullable', 'string'],
        ]);
        $view = in_array($data['view'] ?? null, $access->views(), true) ? (string) $data['view'] : 'team';

        return $access->query($view)
            ->when(isset($data['ids']), fn (Builder $q) => $q->whereIn('review_cycle_participants.id', $data['ids'] ?? []))
            ->with('employee')
            ->get();
    }

    /**
     * Names of the approvers the rows are waiting for.
     *
     * @param  Collection<int, CycleParticipant>  $rows
     * @return array<int, string>
     */
    private function stepNames(Collection $rows): array
    {
        $ids = $rows->flatMap(fn (CycleParticipant $p) => array_filter(array_column($p->approval_steps, 'employee_id')))->unique()->all();

        return Employee::query()->whereIn('id', $ids)->get(['id', 'first_name', 'last_name'])
            ->mapWithKeys(fn (Employee $e) => [$e->id => $e->full_name])->all();
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    private function history(Request $request, WorksheetAccess $access): ?array
    {
        $participant = CycleParticipant::query()->where('review_cycle_id', $access->cycle->id)->find((int) $request->query('history'));
        if ($participant === null || ! $access->canView($participant)) {
            return null;
        }

        return array_values(CycleEvent::query()->where('participant_id', $participant->id)->with('user:id,name')->orderBy('id')->get()
            ->map(fn (CycleEvent $e) => [
                'id' => $e->id,
                'action' => $e->action,
                'details' => $e->details,
                'user' => $e->user?->name,
                'at' => $e->created_at->toIso8601String(),
            ])->all());
    }

    /**
     * The career ladder for one row, for the promotion panel. People who may not see salaries
     * get grade medians only (see CareerLadder).
     *
     * @return array<string, mixed>|null
     */
    private function ladder(Request $request, WorksheetAccess $access): ?array
    {
        $participant = CycleParticipant::query()->where('review_cycle_id', $access->cycle->id)
            ->with('employee.location')->find((int) $request->query('ladder'));
        if ($participant === null || ! $access->canView($participant)) {
            return null;
        }

        $cycle = $access->cycle;
        $structure = PayStructure::forCompany($cycle->currency, CarbonImmutable::parse($cycle->effective_date));
        $ladder = (new CareerLadder($structure))->for(
            $participant->employee,
            $participant->currency ?? $cycle->currency,
            $participant->base_salary,
            showPeople: $this->user($request)->can('salaries.view'),
        );

        return ['participant_id' => $participant->id, 'grade_id' => $participant->grade_id] + $ladder;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
