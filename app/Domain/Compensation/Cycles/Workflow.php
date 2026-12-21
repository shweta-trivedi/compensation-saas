<?php

namespace App\Domain\Compensation\Cycles;

use App\Domain\Compensation\Models\CycleEvent;
use App\Domain\Compensation\Models\CycleParticipant;
use App\Domain\Compensation\Models\ReviewCycle;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saving, submitting, approving and sending back worksheet rows (spec, Part C), with every
 * change written to the cycle history.
 */
final class Workflow
{
    private readonly Recommender $recommender;

    public function __construct(private readonly WorksheetAccess $access)
    {
        $this->recommender = new Recommender($access->cycle);
    }

    public function recommender(): Recommender
    {
        return $this->recommender;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function save(CycleParticipant $p, array $input, string $prefix = '', string $source = 'worksheet'): void
    {
        abort_unless($this->access->canEdit($p), 403, 'You cannot change this row.');

        $before = $p->only(Recommender::FIELDS);
        $this->recommender->apply($p, array_intersect_key($input, array_flip(Recommender::FIELDS)), $prefix);

        $changes = [];
        foreach (Recommender::FIELDS as $field) {
            if ((string) ($before[$field] ?? '') !== (string) ($p->{$field} ?? '')) {
                $changes[$field] = [$before[$field] ?? null, $p->{$field}];
            }
        }
        if ($changes === []) {
            return;
        }

        if ($p->status === ParticipantStatus::NotStarted) {
            $p->status = ParticipantStatus::Draft;
        }
        $p->touched_at = now()->toImmutable();
        $p->save();

        $this->log($p, 'saved', ['changes' => $changes, 'source' => $source]);
    }

    /**
     * Submit rows for approval. Rows that need a comment are left as they are.
     *
     * @param  Collection<int, CycleParticipant>  $rows
     * @return array{submitted: int, need_comment: list<int>}
     */
    public function submit(Collection $rows): array
    {
        $rows = $rows->filter(fn (CycleParticipant $p) => $this->access->canSubmit($p));
        $overBudget = $this->overBudgetManagers();
        $result = ['submitted' => 0, 'need_comment' => []];

        DB::transaction(function () use ($rows, $overBudget, &$result): void {
            foreach ($rows as $p) {
                $flags = array_values(array_diff($p->flags, [Recommender::OVER_BUDGET]));
                if (isset($overBudget[$p->manager_employee_id ?? 0]) && $this->hasIncrease($p)) {
                    $flags[] = Recommender::OVER_BUDGET;
                }
                $p->flags = $flags;
                $this->recommender->calculate($p); // keeps over_budget, refreshes the others

                if (Recommender::needsComment($p)) {
                    $p->save();
                    $result['need_comment'][] = $p->id;

                    continue;
                }

                $p->forceFill([
                    'status' => ParticipantStatus::Submitted,
                    'approval_steps' => WorksheetAccess::stepsFor($p, $this->access->cycle),
                    'step' => 0,
                    'submitted_at' => now(),
                    'touched_at' => now(),
                    'new_salary' => $p->new_salary ?? $p->base_salary,
                ])->save();
                $this->log($p, 'submitted', ['flags' => $p->flags]);
                $result['submitted']++;
            }
        });

        return $result;
    }

    /**
     * Approve rows at the user's step; the last step makes them approved.
     *
     * @param  Collection<int, CycleParticipant>  $rows
     */
    public function approve(Collection $rows): int
    {
        $count = 0;
        DB::transaction(function () use ($rows, &$count): void {
            foreach ($rows as $p) {
                if (! $this->access->canAct($p)) {
                    continue;
                }
                $step = $this->access->currentStep($p);
                $onBehalf = $step !== null && $step['kind'] === WorksheetAccess::STEP_APPROVER
                    && $step['employee_id'] !== $this->access->me?->id;

                $next = (int) $p->step + 1;
                if ($next >= count($p->approval_steps)) {
                    $p->forceFill(['status' => ParticipantStatus::Approved, 'step' => null, 'approved_at' => now()]);
                } else {
                    $p->step = $next;
                }
                $p->save();
                $this->log($p, 'approved', ['step' => $step, 'on_behalf' => $onBehalf]);
                $count++;
            }
        });

        return $count;
    }

    /**
     * @param  Collection<int, CycleParticipant>  $rows
     */
    public function sendBack(Collection $rows, string $comment): int
    {
        $comment = trim($comment);
        if ($comment === '') {
            throw ValidationException::withMessages(['comment' => 'Say why you are sending it back.']);
        }

        $count = 0;
        DB::transaction(function () use ($rows, $comment, &$count): void {
            foreach ($rows as $p) {
                if (! $this->access->canSendBack($p)) {
                    continue;
                }
                $p->forceFill([
                    'status' => ParticipantStatus::Draft,
                    'step' => null,
                    'approval_steps' => [],
                    'submitted_at' => null,
                    'approved_at' => null,
                ])->save();
                $this->log($p, 'sent_back', ['comment' => mb_substr($comment, 0, 2000)]);
                $count++;
            }
        });

        return $count;
    }

    /**
     * Managers whose merit or promotion pool is used above its budget (0 = no manager).
     *
     * @return array<int, true>
     */
    public function overBudgetManagers(): array
    {
        $over = [];
        foreach ((new BudgetReport($this->access->cycle))->rows() as $row) {
            if ($row['people'] === 0) {
                continue;
            }
            foreach (['merit', 'promotion'] as $pool) {
                if (BigDecimal::of($row[$pool]['spent'])->isGreaterThan($row[$pool]['budget'])) {
                    $over[$row['manager_id'] ?? 0] = true;
                }
            }
        }

        return $over;
    }

    private function hasIncrease(CycleParticipant $p): bool
    {
        foreach (['merit_amount', 'promotion_amount', 'adjustment_amount'] as $field) {
            if ($p->{$field} !== null && BigDecimal::of($p->{$field})->isPositive()) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function log(CycleParticipant $p, string $action, array $details): void
    {
        CycleEvent::create([
            'review_cycle_id' => $p->review_cycle_id,
            'participant_id' => $p->id,
            'user_id' => $this->access->user->id,
            'action' => $action,
            'details' => $details,
        ]);
    }

    /**
     * @param  array<string, mixed>  $details
     */
    public static function logCycle(ReviewCycle $cycle, ?int $userId, string $action, array $details = []): void
    {
        CycleEvent::create(['review_cycle_id' => $cycle->id, 'user_id' => $userId, 'action' => $action, 'details' => $details]);
    }
}
