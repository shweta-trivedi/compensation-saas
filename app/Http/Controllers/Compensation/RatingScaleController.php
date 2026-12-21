<?php

namespace App\Http\Controllers\Compensation;

use App\Domain\Compensation\Cycles\CycleStatus;
use App\Domain\Compensation\Cycles\RatingScale;
use App\Domain\Compensation\Models\MeritGridCell;
use App\Domain\Compensation\Models\PerformanceRating;
use App\Domain\Compensation\Models\ReviewCycle;
use App\Domain\Employees\Models\EmployeeRating;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Compensation → Rating scale: the ordered list of performance ratings used by merit grids.
 */
class RatingScaleController extends Controller
{
    public function index(): Response
    {
        $scale = new RatingScale;
        $matched = array_fill_keys($scale->all()->pluck('id')->all(), 0);
        $unmatched = [];

        EmployeeRating::query()
            ->select('rating', DB::raw('count(*) as total'))
            ->groupBy('rating')
            ->orderByDesc('total')
            ->get()
            ->each(function (EmployeeRating $r) use ($scale, &$matched, &$unmatched): void {
                $total = (int) $r->getAttribute('total');
                $rating = $scale->match($r->rating);
                if ($rating !== null) {
                    $matched[$rating->id] += $total;
                } else {
                    $unmatched[] = ['text' => $r->rating, 'count' => $total];
                }
            });

        return Inertia::render('compensation/Ratings', [
            'ratings' => $scale->all()->map(fn (PerformanceRating $r) => [
                'id' => $r->id,
                'label' => $r->label,
                'aliases' => $r->aliases,
                'employees' => $matched[$r->id] ?? 0,
            ])->values(),
            'unmatched' => array_slice($unmatched, 0, 50),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$label, $aliases] = $this->validated($request);
        PerformanceRating::create([
            'label' => $label,
            'aliases' => $aliases,
            'sort_order' => (int) PerformanceRating::query()->max('sort_order') + 1,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Rating “{$label}” added."]);

        return back();
    }

    public function update(Request $request, PerformanceRating $rating): RedirectResponse
    {
        [$label, $aliases] = $this->validated($request, $rating->id);
        $rating->update(['label' => $label, 'aliases' => $aliases]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rating updated.']);

        return back();
    }

    /**
     * Add one imported text as an alias of a rating (from the "not matched" list).
     */
    public function alias(Request $request, PerformanceRating $rating): RedirectResponse
    {
        $text = trim((string) $request->validate(['text' => ['required', 'string', 'max:100']])['text']);
        if ((new RatingScale)->owner($text) === null) {
            $rating->update(['aliases' => [...$rating->aliases, $text]]);
        }

        return back();
    }

    public function move(Request $request, PerformanceRating $rating): RedirectResponse
    {
        $up = $request->validate(['direction' => ['required', 'in:up,down']])['direction'] === 'up';

        DB::transaction(function () use ($rating, $up): void {
            $neighbour = PerformanceRating::query()
                ->where('sort_order', $up ? '<' : '>', $rating->sort_order)
                ->orderBy('sort_order', $up ? 'desc' : 'asc')
                ->lockForUpdate()
                ->first();
            if ($neighbour === null) {
                return;
            }
            [$a, $b] = [$rating->sort_order, $neighbour->sort_order];
            $rating->update(['sort_order' => $b]);
            $neighbour->update(['sort_order' => $a]);
        });

        return back();
    }

    public function destroy(PerformanceRating $rating): RedirectResponse
    {
        $inUse = MeritGridCell::query()
            ->where('performance_rating_id', $rating->id)
            ->whereIn('review_cycle_id', ReviewCycle::query()->where('status', '!=', CycleStatus::Draft->value)->select('id'))
            ->exists();
        if ($inUse) {
            throw ValidationException::withMessages(['rating' => 'This rating is used by a launched review cycle and cannot be deleted. Rename it instead.']);
        }

        $rating->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rating deleted.']);

        return back();
    }

    /**
     * @return array{0: string, 1: list<string>}
     */
    private function validated(Request $request, ?int $exceptId = null): array
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:100'],
            'aliases' => ['nullable', 'string', 'max:1000'],
        ]);

        $label = trim((string) preg_replace('/\s+/u', ' ', (string) $data['label']));
        $aliases = [];
        foreach (explode(',', (string) ($data['aliases'] ?? '')) as $alias) {
            $alias = trim((string) preg_replace('/\s+/u', ' ', $alias));
            if ($alias !== '' && mb_strlen($alias) <= 100 && RatingScale::normalise($alias) !== RatingScale::normalise($label)) {
                $aliases[RatingScale::normalise($alias)] = $alias;
            }
        }

        $scale = new RatingScale;
        foreach ([$label, ...$aliases] as $text) {
            $owner = $scale->owner($text, $exceptId);
            if ($owner !== null) {
                throw ValidationException::withMessages([
                    $text === $label ? 'label' : 'aliases' => "“{$text}” is already used by “{$owner->label}”.",
                ]);
            }
        }

        return [$label, array_values($aliases)];
    }
}
