<?php

namespace App\Domain\Compensation\Cycles;

use App\Domain\Compensation\Models\PerformanceRating;
use Illuminate\Support\Collection;

/**
 * The company's rating scale, loaded once, matching imported rating text to a scale entry.
 */
final class RatingScale
{
    /** @var array<string, PerformanceRating> normalised text => rating */
    private array $lookup = [];

    /** @var Collection<int, PerformanceRating> */
    private Collection $ratings;

    public function __construct()
    {
        $this->ratings = PerformanceRating::query()->orderBy('sort_order')->get();

        foreach ($this->ratings as $rating) {
            foreach ([$rating->label, ...$rating->aliases] as $text) {
                $this->lookup[self::normalise($text)] ??= $rating;
            }
        }
    }

    public static function normalise(string $text): string
    {
        return mb_strtolower((string) preg_replace('/\s+/u', ' ', trim($text)));
    }

    public function match(?string $text): ?PerformanceRating
    {
        if ($text === null || trim($text) === '') {
            return null;
        }

        return $this->lookup[self::normalise($text)] ?? null;
    }

    /**
     * @return Collection<int, PerformanceRating>
     */
    public function all(): Collection
    {
        return $this->ratings;
    }

    /**
     * The entry that already uses this text as its label or an alias, if any.
     */
    public function owner(string $text, ?int $exceptId = null): ?PerformanceRating
    {
        $found = $this->lookup[self::normalise($text)] ?? null;

        return $found !== null && $found->id !== $exceptId ? $found : null;
    }
}
