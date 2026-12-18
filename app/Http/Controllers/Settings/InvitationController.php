<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Tenancy\Actions\InviteUser;
use App\Domain\Tenancy\Authorization\Roles;
use App\Domain\Tenancy\Models\Invitation;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class InvitationController extends Controller
{
    public function store(Request $request, InviteUser $invite): RedirectResponse
    {
        /** @var User $me */
        $me = $request->user();

        $data = $request->validate([
            'email' => [
                'required', 'string', 'email', 'max:255',
                // Email is globally unique: someone already using the app cannot be invited.
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (User::query()->whereRaw('lower(email) = ?', [strtolower((string) $value)])->exists()) {
                        $fail(__('A user with this email address already exists.'));
                    }
                },
            ],
            'role' => ['required', 'string', Rule::in(Roles::all())],
        ]);

        $invitation = $invite->handle($me, $data['email'], $data['role']);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation sent to :email.', ['email' => $invitation->email])]);

        return to_route('users.index');
    }

    /**
     * Revoke a pending invitation. Route binding uses the tenant scope, so another
     * company's invitation is simply "not found".
     */
    public function destroy(Invitation $invitation): RedirectResponse
    {
        abort_unless($invitation->isPending(), 404);

        $invitation->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation revoked.')]);

        return to_route('users.index');
    }
}
