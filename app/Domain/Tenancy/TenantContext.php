<?php

namespace App\Domain\Tenancy;

use App\Domain\Tenancy\Models\Tenant;
use Closure;
use Spatie\Permission\PermissionRegistrar;

/**
 * Holds the company (tenant) the current request or job is working for.
 *
 * Registered as a *scoped* singleton, so it is reset between requests and queue jobs.
 */
class TenantContext
{
    private ?Tenant $tenant = null;

    public function __construct(private readonly PermissionRegistrar $permissions) {}

    public function set(?Tenant $tenant): void
    {
        $this->tenant = $tenant;
        $this->permissions->setPermissionsTeamId($tenant?->id);
    }

    public function get(): ?Tenant
    {
        return $this->tenant;
    }

    public function id(): ?int
    {
        return $this->tenant?->id;
    }

    public function check(): bool
    {
        return $this->tenant !== null;
    }

    public function forget(): void
    {
        $this->set(null);
    }

    /**
     * Run a callback as a specific company, then restore the previous one.
     * Used by super-admin tools, queue jobs, seeders and tests.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function runAs(Tenant $tenant, Closure $callback): mixed
    {
        $previous = $this->tenant;
        $this->set($tenant);

        try {
            return $callback();
        } finally {
            $this->set($previous);
        }
    }
}
