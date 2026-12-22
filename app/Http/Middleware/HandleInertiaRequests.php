<?php

namespace App\Http\Middleware;

use App\Domain\Tenancy\Authorization\Roles;
use App\Domain\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $tenant = app(TenantContext::class)->get();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user,
                'tenant' => $tenant ? ['name' => $tenant->name, 'slug' => $tenant->slug, 'locale' => $tenant->locale()] : null,
                'role' => $user instanceof User && $tenant
                    ? (Roles::labels()[$user->getRoleNames()->first() ?? ''] ?? null)
                    : null,
                'permissions' => $user instanceof User && $tenant
                    ? $user->getAllPermissions()->pluck('name')->values()
                    : [],
                'isSuperAdmin' => $user instanceof User && $user->is_super_admin,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
