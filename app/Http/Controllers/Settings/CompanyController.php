<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Tenancy\Countries;
use App\Domain\Tenancy\Locales;
use App\Domain\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CompanyController extends Controller
{
    public function __construct(private readonly TenantContext $context) {}

    public function edit(): Response
    {
        $tenant = $this->context->get();
        abort_if($tenant === null, 404);

        return Inertia::render('settings/Company', [
            'company' => [
                'name' => $tenant->name,
                'country_code' => $tenant->country_code,
                'default_currency' => $tenant->default_currency,
                'timezone' => $tenant->timezone,
                'locale' => $tenant->locale(),
                'status' => $tenant->status->label(),
                'trial_ends_at' => $tenant->trial_ends_at?->toDateString(),
            ],
            'countries' => Countries::options(),
            'currencies' => Countries::currencies(),
            'locales' => Locales::options(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $tenant = $this->context->get();
        abort_if($tenant === null, 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'country_code' => ['required', 'string', Rule::in(Countries::codes())],
            'default_currency' => ['required', 'string', Rule::in(Countries::currencies())],
            'timezone' => ['required', 'string', 'timezone:all'],
            'locale' => ['sometimes', 'string', Rule::in(Locales::codes())],
        ]);

        if (isset($data['locale'])) {
            $data['settings'] = [...$tenant->settings, 'locale' => $data['locale']];
            unset($data['locale']);
        }

        $tenant->update($data);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Company details updated.')]);

        return to_route('company.edit');
    }
}
