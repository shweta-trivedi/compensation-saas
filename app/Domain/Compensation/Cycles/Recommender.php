<?php

namespace App\Domain\Compensation\Cycles;

use App\Domain\Compensation\Models\CycleParticipant;
use App\Domain\Compensation\Models\ReviewCycle;
use App\Domain\Compensation\PayStructure;
use App\Domain\Organization\Models\Grade;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Works out a participant's recommendation and its policy flags (spec, Part C).
 *
 *   merit amount = base × % ÷ 100        (or % = amount ÷ base × 100)
 *   lump sum     = merit above (band max − base), when the cycle pays it as a lump sum
 *   new salary   = base + (merit − lump sum) + promotion + adjustment
 *
 * Load once per request; it reads the bands and grid of the cycle.
 */
final class Recommender
{
    public const OUTSIDE_GUIDELINE = 'outside_guideline';

    public const ABOVE_MAX = 'above_max';

    public const OVER_BUDGET = 'over_budget';

    public const FIELDS = ['merit_percent', 'merit_amount', 'promotion_amount', 'new_grade_id', 'adjustment_amount', 'comment'];

    private readonly PayStructure $structure;

    private readonly MeritGrid $grid;

    /** @var array<int, Grade|null> */
    private array $grades = [];

    public function __construct(private readonly ReviewCycle $cycle)
    {
        $this->structure = PayStructure::forCompany($cycle->currency, CarbonImmutable::parse($cycle->effective_date));
        $this->grid = new MeritGrid($cycle);
    }

    public function grid(): MeritGrid
    {
        return $this->grid;
    }

    /**
     * Apply input to the row (not saved). Keys left out keep their value.
     *
     * @param  array<string, mixed>  $input
     * @param  string  $prefix  prefix for error keys, e.g. "rows.12."
     *
     * @throws ValidationException
     */
    public function apply(CycleParticipant $p, array $input, string $prefix = ''): void
    {
        $base = BigDecimal::of($p->base_salary ?? '0');
        $errors = [];

        $number = function (string $field, bool $isPercent) use ($input, $prefix, &$errors): ?BigDecimal {
            $value = $input[$field] ?? null;
            if ($value === null || (is_string($value) && trim($value) === '')) {
                return null;
            }
            try {
                $number = BigDecimal::of(str_replace([',', ' '], '', trim((string) $value)))->toScale($isPercent ? 3 : 2, RoundingMode::HalfUp);
            } catch (MathException) {
                $errors[$prefix.$field] = 'Enter a number.';

                return null;
            }
            if ($number->isNegative()) {
                $errors[$prefix.$field] = 'Decreases are not allowed.';
            }
            if ($number->isGreaterThan('9999999999999')) {
                $errors[$prefix.$field] = 'This number is too large.';
            }

            return $number;
        };

        // Merit: % wins when given, otherwise amount.
        if (array_key_exists('merit_percent', $input) || array_key_exists('merit_amount', $input)) {
            $percent = $number('merit_percent', true);
            $amount = $number('merit_amount', false);
            if ($percent !== null) {
                if ($percent->isGreaterThan(100)) {
                    $errors[$prefix.'merit_percent'] = 'Merit cannot be more than 100%.';
                }
                $amount = $base->multipliedBy($percent)->dividedBy(100, 2, RoundingMode::HalfUp);
            } elseif ($amount !== null) {
                $percent = $base->isZero() ? BigDecimal::zero() : $amount->multipliedBy(100)->dividedBy($base, 3, RoundingMode::HalfUp);
            }
            $p->merit_percent = $percent !== null ? (string) $percent : null;
            $p->merit_amount = $amount !== null ? (string) $amount : null;
        }

        if (array_key_exists('promotion_amount', $input)) {
            $p->promotion_amount = ($v = $number('promotion_amount', false)) !== null ? (string) $v : null;
        }
        if (array_key_exists('adjustment_amount', $input)) {
            $p->adjustment_amount = ($v = $number('adjustment_amount', false)) !== null ? (string) $v : null;
        }
        if (array_key_exists('new_grade_id', $input)) {
            $id = $input['new_grade_id'];
            $p->new_grade_id = $id === null || $id === '' ? null : (int) $id;
            if ($p->new_grade_id !== null && $this->grade($p->new_grade_id) === null) {
                $errors[$prefix.'new_grade_id'] = 'Unknown grade.';
            } elseif ($p->new_grade_id !== null && $p->new_grade_id === $p->grade_id) {
                $errors[$prefix.'new_grade_id'] = 'Choose a grade different from the current one.';
            }
        }
        if (array_key_exists('comment', $input)) {
            $comment = trim((string) ($input['comment'] ?? ''));
            if (mb_strlen($comment) > 2000) {
                $errors[$prefix.'comment'] = 'Keep the comment under 2,000 characters.';
            }
            $p->comment = $comment === '' ? null : $comment;
        }

        if ($p->promotion_amount !== null && BigDecimal::of($p->promotion_amount)->isPositive() && $p->new_grade_id === null) {
            $errors[$prefix.'new_grade_id'] = 'Choose the new grade for a promotion.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $this->calculate($p);
    }

    /**
     * Lump sum, new salary and flags from the amounts already on the row.
     */
    public function calculate(CycleParticipant $p): void
    {
        $base = BigDecimal::of($p->base_salary ?? '0');
        $merit = BigDecimal::of($p->merit_amount ?? '0');
        $lump = BigDecimal::zero();

        $currentMax = $this->bandMax($p, $p->grade_id);
        if ($this->cycle->lump_sum_above_max && $currentMax !== null) {
            $room = BigDecimal::max(BigDecimal::zero(), $currentMax->minus($base));
            if ($merit->isGreaterThan($room)) {
                $lump = $merit->minus($room);
            }
        }

        $new = $base->plus($merit)->minus($lump)
            ->plus($p->promotion_amount ?? '0')
            ->plus($p->adjustment_amount ?? '0');

        $p->lump_sum_amount = $lump->isZero() ? null : (string) $lump->toScale(2);
        $p->new_salary = (string) $new->toScale(2);

        $flags = array_values(array_intersect($p->flags, [self::OVER_BUDGET]));

        $guideline = $this->grid->guidelineFor($p);
        if ($guideline !== null && $p->merit_percent !== null) {
            $percent = BigDecimal::of($p->merit_percent);
            if ($percent->isLessThan($guideline['min']) || $percent->isGreaterThan($guideline['max'])) {
                $flags[] = self::OUTSIDE_GUIDELINE;
            }
        }

        $max = $p->new_grade_id !== null ? $this->bandMax($p, $p->new_grade_id) : $currentMax;
        if ($max !== null && $new->isGreaterThan($max)) {
            $flags[] = self::ABOVE_MAX;
        }

        $p->flags = $flags;
    }

    /**
     * Band maximum for the grade in the participant's country, in their salary currency.
     */
    public function bandMax(CycleParticipant $p, ?int $gradeId): ?BigDecimal
    {
        if ($gradeId === null || $p->country_code === null || $p->currency === null) {
            return null;
        }

        if ($gradeId === $p->grade_id && $p->band_max !== null && $p->band_currency !== null) {
            [$max, $currency] = [$p->band_max, $p->band_currency];
        } else {
            $band = $this->structure->bandForGrade($gradeId, $p->country_code, $p->employee->job_family_id);
            if ($band === null) {
                return null;
            }
            [$max, $currency] = [$band->max_salary, $band->currency];
        }

        $converted = $this->structure->converter()->convert($max, $currency, $p->currency);

        return $converted === null ? null : BigDecimal::of($converted);
    }

    public static function needsComment(CycleParticipant $p): bool
    {
        return $p->flags !== [] && ($p->comment === null || trim($p->comment) === '');
    }

    /**
     * @return array<string, string>
     */
    public static function flagLabels(): array
    {
        return [
            self::OUTSIDE_GUIDELINE => 'Outside the merit guideline',
            self::ABOVE_MAX => 'Above band maximum',
            self::OVER_BUDGET => 'Team is over budget',
        ];
    }

    private function grade(int $id): ?Grade
    {
        return $this->grades[$id] ??= Grade::query()->find($id);
    }
}
