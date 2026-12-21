<?php

namespace App\Http\Controllers\Compensation;

use App\Domain\Compensation\Models\ExchangeRate;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Compensation → Exchange rates: manual rates against the company currency.
 */
class ExchangeRateController extends Controller
{
    public function __construct(private readonly TenantContext $context) {}

    public function index(Request $request): Response
    {
        $today = CarbonImmutable::today()->toDateString();
        $rates = ExchangeRate::query()->orderBy('currency')->orderByDesc('effective_from')->get();

        // The rate in use today per currency is the latest one on or before today.
        $inUse = $rates->filter(fn (ExchangeRate $r) => $r->effective_from->toDateString() <= $today)
            ->groupBy('currency')->map(fn ($group) => $group->first()?->id);

        return Inertia::render('compensation/Rates', [
            'companyCurrency' => $this->tenant()->default_currency,
            'rates' => $rates->map(fn (ExchangeRate $r) => [
                'id' => $r->id,
                'currency' => $r->currency,
                'rate' => rtrim(rtrim($r->rate, '0'), '.'),
                'effective_from' => $r->effective_from->toDateString(),
                'in_use' => $inUse->get($r->currency) === $r->id,
            ])->values(),
            'canManage' => (bool) $request->user()?->can('bands.manage'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tenant = $this->tenant();
        $data = $request->validate([
            'currency' => ['required', 'string', 'regex:/^[A-Za-z]{3}$/', Rule::notIn([$tenant->default_currency, strtolower($tenant->default_currency)])],
            'rate' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
        ], ['currency.not_in' => 'This is your company currency; it does not need a rate.']);

        ExchangeRate::query()->updateOrCreate(
            ['currency' => strtoupper($data['currency']), 'effective_from' => $data['effective_from']],
            ['rate' => (string) $data['rate'], 'created_by' => $request->user()?->id],
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rate saved.']);

        return back();
    }

    public function destroy(ExchangeRate $rate): RedirectResponse
    {
        $rate->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rate deleted.']);

        return back();
    }

    private function tenant(): Tenant
    {
        $tenant = $this->context->get();
        abort_if($tenant === null, 403);

        return $tenant;
    }
}
