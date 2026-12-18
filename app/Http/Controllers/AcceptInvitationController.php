<?php

namespace App\Http\Controllers;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Domain\Tenancy\Actions\AcceptInvitation;
use App\Domain\Tenancy\Authorization\Roles;
use App\Domain\Tenancy\Models\Invitation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public page reached from the invitation email: set your name and password to join.
 */
class AcceptInvitationController extends Controller
{
    use PasswordValidationRules, ProfileValidationRules;

    public function show(string $token): Response
    {
        $invitation = Invitation::findByToken($token);

        return Inertia::render('auth/AcceptInvitation', [
            'token' => $token,
            'invitation' => $invitation && $invitation->isUsable() ? [
                'email' => $invitation->email,
                'company' => $invitation->tenant->name,
                'role' => Roles::labels()[$invitation->role] ?? $invitation->role,
            ] : null,
            'error' => $this->problem($invitation),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function store(Request $request, string $token, AcceptInvitation $accept): RedirectResponse
    {
        $invitation = Invitation::findByToken($token);

        if ($invitation === null || ! $invitation->isUsable()) {
            // The page itself explains what is wrong with the link.
            return redirect()->route('invitations.show', ['token' => $token]);
        }

        if (User::query()->whereRaw('lower(email) = ?', [strtolower($invitation->email)])->exists()) {
            throw ValidationException::withMessages([
                'email' => __('An account with this email address already exists. Please log in instead.'),
            ]);
        }

        /** @var array{name: string, password: string} $data */
        $data = $request->validate([
            'name' => $this->nameRules(),
            'password' => $this->passwordRules(),
        ]);

        $user = $accept->handle($invitation, $data['name'], $data['password']);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }

    private function problem(?Invitation $invitation): ?string
    {
        return match (true) {
            $invitation === null => 'This invitation link is invalid.',
            ! $invitation->isPending() => 'This invitation has already been used.',
            $invitation->isExpired() => 'This invitation has expired. Ask your administrator to send a new one.',
            default => null,
        };
    }
}
