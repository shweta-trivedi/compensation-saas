<?php

namespace App\Domain\Tenancy\Actions;

use App\Domain\Tenancy\Authorization\Roles;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;
use App\Domain\Tenancy\TenantStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Sign-up: creates the company and its first user (Org Admin) together.
 * Runs in one transaction, so a failure never leaves a company without an admin or vice versa.
 */
class RegisterTenant
{
    public const TRIAL_DAYS = 14;

    public function __construct(private readonly TenantContext $context) {}

    /**
     * @param  array{company_name: string, country_code: string, default_currency: string, timezone: string}  $company
     * @param  array{name: string, email: string, password: string}  $admin
     */
    public function handle(array $company, array $admin): User
    {
        return DB::transaction(function () use ($company, $admin): User {
            $tenant = Tenant::create([
                'name' => $company['company_name'],
                'slug' => Tenant::uniqueSlug($company['company_name']),
                'country_code' => $company['country_code'],
                'default_currency' => $company['default_currency'],
                'timezone' => $company['timezone'],
                'status' => TenantStatus::Trial,
                'trial_ends_at' => now()->addDays(self::TRIAL_DAYS),
            ]);

            $user = new User([
                'name' => $admin['name'],
                'email' => $admin['email'],
                'password' => $admin['password'],
            ]);
            $user->tenant()->associate($tenant);
            $user->save();

            $this->context->runAs($tenant, fn () => $user->assignRole(Roles::ORG_ADMIN));

            return $user;
        });
    }
}
