<?php

namespace App\Domain\Compensation\Cycles;

use App\Domain\Compensation\Models\CycleParticipant;
use App\Domain\Compensation\Models\MeritGridCell;
use App\Domain\Compensation\Models\ReviewCycle;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * A cycle's merit grid, loaded once: the guideline for a participant (rating × band position),
 * scaled by their proration factor.
 */
final class MeritGrid
{
    public const POSITIONS = ['below', 'q1', 'q2', 'q3', 'q4', 'above'];

    /** @var array<string, MeritGridCell> "rating|position" => cell */
    private array $cells = [];

    public function __construct(ReviewCycle $cycle)
    {
        MeritGridCell::query()->where('review_cycle_id', $cycle->id)->get()
            ->each(function (MeritGridCell $cell): void {
                $this->cells[$cell->performance_rating_id.'|'.$cell->position] = $cell;
            });
    }

    public function isEmpty(): bool
    {
        return $this->cells === [];
    }

    /**
     * @return array{guideline: string, min: string, max: string}|null null when the grid has no advice
     */
    public function guidelineFor(CycleParticipant $participant): ?array
    {
        if ($participant->performance_rating_id === null || $participant->position === null) {
            return null;
        }

        $cell = $this->cells[$participant->performance_rating_id.'|'.$participant->position] ?? null;
        if ($cell === null) {
            return null;
        }

        $factor = BigDecimal::of($participant->proration_factor);
        $scale = fn (string $percent): string => (string) BigDecimal::of($percent)->multipliedBy($factor)->toScale(2, RoundingMode::HalfUp);

        return [
            'guideline' => $scale($cell->guideline_percent),
            'min' => $scale($cell->min_percent),
            'max' => $scale($cell->max_percent),
        ];
    }
}
