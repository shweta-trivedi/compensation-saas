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

    /** Explicit cross-company platform work (see runAsPlatform). */
    private bool $platform = false;

    public function __construct(private readonly PermissionRegistrar $permissions) {}

    public function set(?Tenant $tenant): void
    {
        $this->tenant = $tenant;
        $this->permissions->setPermissionsTeamId($tenant?->id);
        $this->syncDatabase();
    }

    /**
     * Whether the database lets this session past the company lock (RowLevelSecurity): only when
     * no company is set, and only for trusted server processes or explicit platform work.
     */
    public function bypassesRowSecurity(): bool
    {
        return $this->tenant === null && ($this->platform || app()->runningInConsole());
    }

    /**
     * Tell the database which company this session may see.
     */
    public function syncDatabase(): void
    {
        RowLevelSecurity::apply($this->id(), $this->bypassesRowSecurity());
    }

    /**
     * Run cross-company platform work (for example usage statistics for the super-admin panel),
     * then restore. Inside, no company is set and the database lock is bypassed, so use it only
     * for platform-owner features, never for a company user's request.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function runAsPlatform(Closure $callback): mixed
    {
        $previous = [$this->tenant, $this->platform];
        $this->platform = true;
        $this->set(null);

        try {
            return $callback();
        } finally {
            [$tenant, $this->platform] = $previous;
            $this->set($tenant);
        }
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
