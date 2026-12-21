<?php

namespace App\Domain\Tenancy\Http\Middleware;

use App\Domain\Tenancy\TenantContext;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs on every web request:
 *  - sets the logged-in user's company as the current tenant (and as the roles "team")
 *  - logs out users who were disabled, or whose company is suspended/cancelled/deleted
 */
class SetCurrentTenant
{
    /** Pages that only make sense inside a company. */
    private const COMPANY_ROUTES = [
        'dashboard', 'employees.*', 'imports.*', 'organization.*', 'users.*', 'company.*',
        'bands.*', 'rates.*', 'ratings.*', 'cycles.*', 'worksheet.*',
        'invitations.store', 'invitations.destroy',
    ];

    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            $this->context->forget();

            return $next($request);
        }

        if (! $user->isActive()) {
            return $this->logout($request, __('Your account has been disabled. Please contact your administrator.'));
        }

        if ($user->tenant_id === null) {
            // Platform super admins are not part of any company.
            if ($user->is_super_admin) {
                $this->context->forget();

                // Company pages have nothing to show without a company: send them to the back office.
                if ($request->routeIs(...self::COMPANY_ROUTES)) {
                    return redirect('/admin');
                }

                return $next($request);
            }

            return $this->logout($request, __('Your account is not linked to a company.'));
        }

        $tenant = $user->tenant;

        if ($tenant === null || ! $tenant->isAccessible()) {
            return $this->logout($request, __('Your company account is not active. Please contact support.'));
        }

        $this->context->set($tenant);

        return $next($request);
    }

    private function logout(Request $request, string $message): Response
    {
        $this->context->forget();
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            abort(403, $message);
        }

        return redirect()->route('login')->with('status', $message);
    }
}
