<?php

namespace App\Domain\Compensation\Cycles;

use App\Domain\Compensation\Models\CycleParticipant;
use App\Domain\Compensation\Models\ReviewCycle;
use App\Domain\Employees\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * What one user may see and do in one cycle's worksheet (spec, Part C "Who sees and edits a row").
 *
 * A login is matched to an employee record by email, in the same company.
 */
final class WorksheetAccess
{
    public const STEP_APPROVER = 'approver';

    public const STEP_FINANCE = 'finance';

    public const STEP_HR = 'hr';

    public readonly ?Employee $me;

    public readonly bool $manage;

    public readonly bool $hr;

    public readonly bool $finance;

    public readonly bool $team;

    public function __construct(public readonly User $user, public readonly ReviewCycle $cycle)
    {
        $this->me = self::employeeFor($user);
        $this->manage = $user->can('cycles.manage');
        $this->hr = $user->can('cycles.approve-hr');
        $this->finance = $user->can('cycles.approve-finance');
        $this->team = $user->can('worksheets.edit-own-team');
    }

    public static function employeeFor(User $user): ?Employee
    {
        if ($user->email === '') {
            return null;
        }

        return Employee::query()->whereRaw('lower(email) = ?', [mb_strtolower($user->email)])->orderBy('id')->first();
    }

    public function seesEverything(): bool
    {
        return $this->manage || $this->hr;
    }

    /**
     * Plans the row: their manager, or HR/Comp for anyone.
     */
    public function isPlanner(CycleParticipant $p): bool
    {
        return $this->manage
            || ($this->team && $this->me !== null && $p->manager_employee_id === $this->me->id);
    }

    /**
     * The row is waiting at a step this user may act on.
     */
    public function canAct(CycleParticipant $p): bool
    {
        $step = $this->currentStep($p);
        if ($step === null) {
            return false;
        }

        return $this->hr
            || match ($step['kind']) {
                self::STEP_APPROVER => $this->me !== null && $step['employee_id'] === $this->me->id,
                self::STEP_FINANCE => $this->finance,
                default => false,
            };
    }

    public function canView(CycleParticipant $p): bool
    {
        return $this->seesEverything()
            || $this->isPlanner($p)
            || $this->canAct($p)
            || ($this->me !== null && in_array($this->me->id, array_column($p->approval_steps, 'employee_id'), true))
            || ($this->finance && $this->user->can('salaries.view'));
    }

    public function canEdit(CycleParticipant $p): bool
    {
        if (! $this->cycle->isOpen() || ! $p->eligible) {
            return false;
        }

        return match ($p->status) {
            ParticipantStatus::NotStarted, ParticipantStatus::Draft => $this->isPlanner($p),
            ParticipantStatus::Submitted => $this->canAct($p) || $this->manage,
            ParticipantStatus::Approved => false,
        };
    }

    public function canSubmit(CycleParticipant $p): bool
    {
        return $this->cycle->isOpen() && $p->eligible
            && in_array($p->status, [ParticipantStatus::NotStarted, ParticipantStatus::Draft], true)
            && $this->isPlanner($p);
    }

    public function canSendBack(CycleParticipant $p): bool
    {
        return $this->cycle->isOpen()
            && ($this->canAct($p) || ($this->manage && in_array($p->status, [ParticipantStatus::Submitted, ParticipantStatus::Approved], true)));
    }

    /**
     * @return array{kind: string, employee_id: int|null}|null
     */
    public function currentStep(CycleParticipant $p): ?array
    {
        if ($p->status !== ParticipantStatus::Submitted || $p->step === null) {
            return null;
        }

        return $p->approval_steps[$p->step] ?? null;
    }

    /**
     * Rows for a worksheet view: team (my direct reports), approvals (waiting for me) or all.
     *
     * @return Builder<CycleParticipant>
     */
    public function query(string $view): Builder
    {
        $t = 'review_cycle_participants';
        $query = CycleParticipant::query()->where("{$t}.review_cycle_id", $this->cycle->id)->where("{$t}.eligible", true);
        $meId = $this->me?->id;

        return match ($view) {
            'team' => $meId === null || ! $this->team
                ? $query->whereRaw('false')
                : $query->where("{$t}.manager_employee_id", $meId),
            'approvals' => $query->where("{$t}.status", ParticipantStatus::Submitted->value)
                ->where(function (Builder $q) use ($meId): void {
                    if ($this->hr) {
                        $q->whereRaw('true');

                        return;
                    }
                    $q->whereRaw('false');
                    if ($meId !== null) {
                        $q->orWhereRaw("(review_cycle_participants.approval_steps -> review_cycle_participants.step) ->> 'kind' = ? and ((review_cycle_participants.approval_steps -> review_cycle_participants.step) ->> 'employee_id')::bigint = ?", [self::STEP_APPROVER, $meId]);
                    }
                    if ($this->finance) {
                        $q->orWhereRaw("(review_cycle_participants.approval_steps -> review_cycle_participants.step) ->> 'kind' = ?", [self::STEP_FINANCE]);
                    }
                }),
            default => $this->seesEverything() ? $query : $query->whereRaw('false'),
        };
    }

    /**
     * Views this user has, in order.
     *
     * @return list<string>
     */
    public function views(): array
    {
        return array_values(array_filter([
            $this->team && $this->me !== null ? 'team' : null,
            'approvals',
            $this->seesEverything() ? 'all' : null,
        ]));
    }

    /**
     * Approval steps for a row being submitted.
     *
     * @return list<array{kind: string, employee_id: int|null}>
     */
    public static function stepsFor(CycleParticipant $p, ReviewCycle $cycle): array
    {
        $steps = [];
        $seen = [];
        foreach ([$p->approver_1_employee_id, $p->approver_2_employee_id, $p->approver_3_employee_id] as $id) {
            if ($id === null || $id === $p->manager_employee_id || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $steps[] = ['kind' => self::STEP_APPROVER, 'employee_id' => $id];
        }
        if ($cycle->finance_approval) {
            $steps[] = ['kind' => self::STEP_FINANCE, 'employee_id' => null];
        }
        $steps[] = ['kind' => self::STEP_HR, 'employee_id' => null];

        return $steps;
    }
}
