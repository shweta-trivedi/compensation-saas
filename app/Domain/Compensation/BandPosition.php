<?php

namespace App\Domain\Compensation;

use App\Domain\Compensation\Models\SalaryBand;

/**
 * Where a salary sits in its band. When no band (or no rate) applies, only `reason` is set.
 */
final readonly class BandPosition
{
    public const BELOW = 'below';

    public const ABOVE = 'above';

    public function __construct(
        public ?SalaryBand $band = null,
        public ?string $salaryInBandCurrency = null,
        public ?string $compaRatio = null,     // e.g. "0.95"
        public ?string $penetration = null,    // % of the min–max range, e.g. "37.5"
        public ?string $position = null,      // below | q1 | q2 | q3 | q4 | above
        public ?string $reason = null,
    ) {}

    public static function missing(string $reason): self
    {
        return new self(reason: $reason);
    }

    public function label(): string
    {
        return match ($this->position) {
            self::BELOW => 'Below range',
            'q1' => 'Q1',
            'q2' => 'Q2',
            'q3' => 'Q3',
            'q4' => 'Q4',
            self::ABOVE => 'Above range',
            default => 'No band',
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'band' => $this->band ? [
                'id' => $this->band->id,
                'grade' => $this->band->grade->code,
                'country' => $this->band->country_code,
                'job_family' => $this->band->jobFamily?->name,
                'currency' => $this->band->currency,
                'min' => $this->band->min_salary,
                'mid' => $this->band->mid_salary,
                'max' => $this->band->max_salary,
            ] : null,
            'salary_in_band_currency' => $this->salaryInBandCurrency,
            'compa_ratio' => $this->compaRatio,
            'penetration' => $this->penetration,
            'position' => $this->position,
            'position_label' => $this->label(),
            'reason' => $this->reason,
        ];
    }
}
