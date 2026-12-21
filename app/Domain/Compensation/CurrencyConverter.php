<?php

namespace App\Domain\Compensation;

use App\Domain\Compensation\Models\ExchangeRate;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * Converts amounts between currencies using the company's manual exchange rates.
 * Every rate is "1 unit = rate × company currency", so A → B goes through the company currency.
 * Load once per request: rates in effect on the given date are read in one query.
 */
final class CurrencyConverter
{
    /** @var array<string, BigDecimal> currency => rate to the company currency */
    private array $rates = [];

    public function __construct(private readonly string $companyCurrency, ?CarbonImmutable $on = null)
    {
        $on ??= CarbonImmutable::today();

        // Latest rate on or before the date, per currency.
        ExchangeRate::query()
            ->where('effective_from', '<=', $on->toDateString())
            ->orderBy('effective_from')
            ->get(['currency', 'rate'])
            ->each(function (ExchangeRate $r): void {
                $this->rates[$r->currency] = BigDecimal::of($r->rate);
            });

        $this->rates[$companyCurrency] = BigDecimal::one();
    }

    public function canConvert(string $from, string $to): bool
    {
        return $from === $to || (isset($this->rates[$from]) && isset($this->rates[$to]));
    }

    /**
     * @return string|null the converted amount with 2 decimals, or null when a rate is missing
     */
    public function convert(string $amount, string $from, string $to): ?string
    {
        if ($from === $to) {
            return (string) BigDecimal::of($amount)->toScale(2, RoundingMode::HalfUp);
        }

        if (! $this->canConvert($from, $to)) {
            return null;
        }

        return (string) BigDecimal::of($amount)
            ->multipliedBy($this->rates[$from])
            ->dividedBy($this->rates[$to], 2, RoundingMode::HalfUp);
    }

    public function missingRateFor(string $from, string $to): ?string
    {
        foreach ([$from, $to] as $currency) {
            if (! isset($this->rates[$currency])) {
                return $currency;
            }
        }

        return null;
    }

    /**
     * How many company-currency units one unit of the currency is worth, or null without a rate.
     */
    public function rateToCompany(string $currency): ?string
    {
        return isset($this->rates[$currency]) ? (string) $this->rates[$currency] : null;
    }

    public function companyCurrency(): string
    {
        return $this->companyCurrency;
    }
}
