<?php

namespace App\Domain\Tenancy\Actions;

use App\Domain\Tenancy\Models\Invitation;
use App\Domain\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Turn a valid invitation into a user account in the inviting company.
 * The email counts as verified: the person proved it by opening the emailed link.
 */
class AcceptInvitation
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Invitation $invitation, string $name, string $password): User
    {
        return DB::transaction(function () use ($invitation, $name, $password): User {
            $user = new User([
                'name' => $name,
                'email' => $invitation->email,
                'password' => $password,
            ]);
            $user->tenant_id = $invitation->tenant_id;
            $user->email_verified_at = now();
            $user->save();

            $this->context->runAs($invitation->tenant, fn () => $user->assignRole($invitation->role));

            $invitation->forceFill(['accepted_at' => now()])->save();

            return $user;
        });
    }
}
