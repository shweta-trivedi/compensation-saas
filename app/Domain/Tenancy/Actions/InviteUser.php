<?php

namespace App\Domain\Tenancy\Actions;

use App\Domain\Tenancy\Models\Invitation;
use App\Domain\Tenancy\Notifications\InvitationNotification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Invite someone to the current company. Re-inviting the same email replaces the
 * previous pending invitation (new link, new expiry).
 */
class InviteUser
{
    public function handle(User $inviter, string $email, string $role): Invitation
    {
        $email = Str::lower(trim($email));
        $token = Str::random(64);

        $invitation = DB::transaction(function () use ($inviter, $email, $role, $token): Invitation {
            Invitation::query()->pending()->whereRaw('lower(email) = ?', [$email])->delete();

            return Invitation::create([
                'email' => $email,
                'role' => $role,
                'token_hash' => Invitation::hashToken($token),
                'invited_by' => $inviter->id,
                'expires_at' => now()->addDays(Invitation::VALID_DAYS),
            ]);
        });

        Notification::route('mail', $email)->notify(new InvitationNotification($invitation, $token));

        return $invitation;
    }
}
