<?php

namespace App\Http\Controllers\Compensation;

use App\Domain\Compensation\Cycles\MeritGrid;
use App\Domain\Compensation\Cycles\ScenarioSimulator;
use App\Domain\Compensation\Cycles\Workflow;
use App\Domain\Compensation\Models\CycleScenario;
use App\Domain\Compensation\Models\MeritGridCell;
use App\Domain\Compensation\Models\PerformanceRating;
use App\Domain\Compensation\Models\ReviewCycle;
use App\Http\Controllers\Controller;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Review cycle → Scenarios: save "what if" budget scenarios and, if one is chosen, turn its merit
 * rule into the cycle's merit grid.
 */
class ScenarioController extends Controller
{
    /** Merit grid range written by "Use as merit grid": guideline ± this many points. */
    public const GRID_SPREAD = '1';

    public const MAX_SCENARIOS = 8;

    public function store(Request $request, ReviewCycle $cycle): RedirectResponse
    {
        if ($cycle->scenarios()->count() >= self::MAX_SCENARIOS) {
            throw ValidationException::withMessages(['scenario' => 'Up to '.self::MAX_SCENARIOS.' scenarios per cycle. Delete one first.']);
        }

        [$name, $settings] = $this->validated($request);
        $cycle->scenarios()->create(['name' => $name, 'settings' => $settings, 'created_by' => $request->user()?->id]);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Added scenario “{$name}”."]);

        return to_route('cycles.show', ['cycle' => $cycle, 'tab' => 'scenarios']);
    }

    public function update(Request $request, ReviewCycle $cycle, CycleScenario $scenario): RedirectResponse
    {
        [$name, $settings] = $this->validated($request);
        $scenario->update(['name' => $name, 'settings' => $settings]);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Saved “{$name}”."]);

        return to_route('cycles.show', ['cycle' => $cycle, 'tab' => 'scenarios']);
    }

    public function destroy(ReviewCycle $cycle, CycleScenario $scenario): RedirectResponse
    {
        $scenario->delete();

        return to_route('cycles.show', ['cycle' => $cycle, 'tab' => 'scenarios']);
    }

    /**
     * Write the scenario's merit rule into the merit grid (guideline ± GRID_SPREAD).
     */
    public function apply(Request $request, ReviewCycle $cycle, CycleScenario $scenario): RedirectResponse
    {
        abort_if($cycle->isClosed(), 422, 'This cycle is closed.');

        $settings = $scenario->settings;
        $ratings = PerformanceRating::query()->pluck('id')->all();
        $existing = MeritGridCell::query()->where('review_cycle_id', $cycle->id)->get();
        $spread = BigDecimal::of(self::GRID_SPREAD);

        $cells = [];
        $cell = function (int $ratingId, string $position, BigDecimal $guideline, ?BigDecimal $min = null, ?BigDecimal $max = null) use (&$cells, $spread): void {
            $g = $guideline->toScale(3, RoundingMode::HalfUp);
            $cells[] = [
                'performance_rating_id' => $ratingId,
                'position' => $position,
                'guideline_percent' => (string) $g,
                'min_percent' => (string) ($min ?? BigDecimal::max(BigDecimal::zero(), $g->minus($spread)))->toScale(3, RoundingMode::HalfUp),
                'max_percent' => (string) ($max ?? BigDecimal::min(BigDecimal::of(100), $g->plus($spread)))->toScale(3, RoundingMode::HalfUp),
            ];
        };

        switch ($settings['merit_mode']) {
            case 'grid':
                $factor = BigDecimal::of((string) $settings['grid_factor']);
                foreach ($existing as $c) {
                    $scale = fn (string $v) => BigDecimal::min(BigDecimal::of(100), BigDecimal::of($v)->multipliedBy($factor));
                    $cell($c->performance_rating_id, $c->position, $scale($c->guideline_percent), $scale($c->min_percent), $scale($c->max_percent));
                }
                break;
            case 'by_rating':
                foreach ($ratings as $ratingId) {
                    $percent = ($settings['by_rating'] ?? [])[(string) $ratingId] ?? null;
                    if ($percent === null) {
                        continue;
                    }
                    foreach (MeritGrid::POSITIONS as $position) {
                        $cell($ratingId, $position, BigDecimal::of((string) $percent));
                    }
                }
                break;
            default:
                foreach ($ratings as $ratingId) {
                    foreach (MeritGrid::POSITIONS as $position) {
                        $cell($ratingId, $position, BigDecimal::of((string) $settings['merit_percent']));
                    }
                }
        }

        DB::transaction(function () use ($cycle, $cells): void {
            MeritGridCell::query()->where('review_cycle_id', $cycle->id)->delete();
            foreach ($cells as $row) {
                MeritGridCell::create([...$row, 'review_cycle_id' => $cycle->id]);
            }
        });
        Workflow::logCycle($cycle, $request->user()?->id, 'grid', ['cells' => count($cells), 'from_scenario' => $scenario->name]);

        Inertia::flash('toast', ['type' => 'success', 'message' => "The merit grid now follows “{$scenario->name}”."]);

        return to_route('cycles.show', ['cycle' => $cycle, 'tab' => 'grid']);
    }

    /**
     * @return array{string, array<string, mixed>}
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'merit_mode' => ['required', Rule::in(ScenarioSimulator::MERIT_MODES)],
            'merit_percent' => ['required_if:merit_mode,flat', 'nullable', 'numeric', 'min:0', 'max:100'],
            'by_rating' => ['required_if:merit_mode,by_rating', 'nullable', 'array'],
            'by_rating.*' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'grid_factor' => ['required_if:merit_mode,grid', 'nullable', 'numeric', 'min:0', 'max:5'],
            'promotion_mode' => ['required', Rule::in(ScenarioSimulator::PROMOTION_MODES)],
            'promotion_rate' => ['required_if:promotion_mode,model', 'nullable', 'numeric', 'min:0', 'max:100'],
            'promotion_increase' => ['required_if:promotion_mode,model', 'nullable', 'numeric', 'min:0', 'max:100'],
        ], [
            'merit_percent.required_if' => 'Enter the merit %.',
            'grid_factor.required_if' => 'Enter how much of the grid to use, e.g. 1 = as is.',
            'promotion_rate.required_if' => 'Enter the share of people promoted.',
            'promotion_increase.required_if' => 'Enter the promotion raise %.',
        ]);

        $settings = ['merit_mode' => $data['merit_mode'], 'promotion_mode' => $data['promotion_mode']];
        $number = fn (mixed $v): string => (string) BigDecimal::of((string) $v)->strippedOfTrailingZeros();

        match ($data['merit_mode']) {
            'flat' => $settings['merit_percent'] = $number($data['merit_percent']),
            'grid' => $settings['grid_factor'] = $number($data['grid_factor']),
            default => $settings['by_rating'] = $this->byRating($data['by_rating'] ?? [], $number), // by_rating
        };
        if ($data['promotion_mode'] === 'model') {
            $settings['promotion_rate'] = $number($data['promotion_rate']);
            $settings['promotion_increase'] = $number($data['promotion_increase']);
        }

        return [trim($data['name']), $settings];
    }

    /**
     * Keep only this company's ratings, and only filled-in percentages.
     *
     * @param  array<int|string, mixed>  $input
     * @param  callable(mixed): string  $number
     * @return array<string, string>
     */
    private function byRating(array $input, callable $number): array
    {
        $known = PerformanceRating::query()->pluck('id')->map(fn ($id) => (string) $id)->all();
        $out = [];
        foreach ($input as $id => $percent) {
            if ($percent === null || $percent === '' || ! in_array((string) $id, $known, true)) {
                continue;
            }
            $out[(string) $id] = $number($percent);
        }
        if ($out === []) {
            throw ValidationException::withMessages(['by_rating' => 'Enter a % for at least one rating.']);
        }

        return $out;
    }
}
