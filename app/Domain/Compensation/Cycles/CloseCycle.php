<?php

namespace App\Domain\Compensation\Cycles;

use App\Domain\Compensation\Models\CycleParticipant;
use App\Domain\Compensation\Models\ReviewCycle;
use App\Domain\Employees\CompensationReason;
use App\Domain\Employees\Models\Employee;
use App\Domain\Employees\Models\EmployeeCompensation;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Closes a cycle and writes approved changes to salary history (C-12).
 */
final class CloseCycle
{
    /**
     * @return array{applied: int, promotions: int}
     *
     * @throws ValidationException when rows are still in progress or salaries changed since launch
     */
    public function close(ReviewCycle $cycle, ?int $userId): array
    {
        abort_unless($cycle->isOpen(), 422, 'Only an open cycle can be closed.');

        return DB::transaction(function () use ($cycle, $userId): array {
            ReviewCycle::query()->whereKey($cycle->id)->lockForUpdate()->first();

            $pending = CycleParticipant::query()->where('review_cycle_id', $cycle->id)->where('eligible', true)
                ->whereIn('status', [ParticipantStatus::Draft->value, ParticipantStatus::Submitted->value])->count();
            if ($pending > 0) {
                throw ValidationException::withMessages(['close' => "{$pending} rows are still in draft or waiting for approval. Finish or send them back first."]);
            }

            $effective = CarbonImmutable::parse($cycle->effective_date);
            $rows = CycleParticipant::query()->where('review_cycle_id', $cycle->id)
                ->where('status', ParticipantStatus::Approved->value)
                ->with(['employee.currentCompensation'])
                ->get()
                ->filter(fn (CycleParticipant $p) => $this->changes($p));

            $conflicts = [];
            foreach ($rows as $p) {
                $current = $p->employee->currentCompensation;
                $name = $p->employee->full_name.' ('.$p->employee->employee_code.')';
                if ($current === null) {
                    $conflicts[] = "{$name}: has no current salary any more.";
                } elseif (! BigDecimal::of($current->base_salary)->isEqualTo($p->base_salary ?? '0') || $current->currency !== $p->currency) {
                    $conflicts[] = "{$name}: salary changed since the cycle was launched.";
                } elseif (! $current->effective_from->lessThan($effective)) {
                    $conflicts[] = "{$name}: the current salary already starts on or after {$effective->toDateString()}.";
                }
            }
            if ($conflicts !== []) {
                $messages = [];
                foreach (array_slice($conflicts, 0, 50) as $i => $message) {
                    $messages["close.{$i}"] = $message;
                }
                throw ValidationException::withMessages($messages);
            }

            $promotions = 0;
            foreach ($rows as $p) {
                /** @var EmployeeCompensation $current */
                $current = $p->employee->currentCompensation;
                $current->update(['effective_to' => $effective->subDay()->toDateString()]);

                $promoted = $p->new_grade_id !== null || BigDecimal::of($p->promotion_amount ?? '0')->isPositive();
                $reason = match (true) {
                    $promoted => CompensationReason::Promotion,
                    BigDecimal::of($p->merit_amount ?? '0')->isPositive() => CompensationReason::Merit,
                    default => CompensationReason::Adjustment,
                };

                EmployeeCompensation::create([
                    'employee_id' => $p->employee_id,
                    'effective_from' => $effective->toDateString(),
                    'base_salary' => $p->new_salary,
                    'currency' => $p->currency,
                    'variable_target_percent' => $current->variable_target_percent,
                    'reason' => $reason,
                    'created_by' => $userId,
                ]);

                if ($p->new_grade_id !== null) {
                    Employee::query()->whereKey($p->employee_id)->update(['grade_id' => $p->new_grade_id]);
                    $promotions++;
                }
            }

            $cycle->update(['status' => CycleStatus::Closed, 'closed_at' => now()]);
            $result = ['applied' => $rows->count(), 'promotions' => $promotions];
            Workflow::logCycle($cycle, $userId, 'closed', $result);

            return $result;
        });
    }

    private function changes(CycleParticipant $p): bool
    {
        return $p->new_grade_id !== null
            || ($p->new_salary !== null && ! BigDecimal::of($p->new_salary)->isEqualTo($p->base_salary ?? '0'));
    }
}
