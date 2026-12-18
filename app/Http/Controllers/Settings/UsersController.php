<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Tenancy\Authorization\Roles;
use App\Domain\Tenancy\Models\Invitation;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;
use App\Domain\Tenancy\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings → Users: the company's users and pending invitations.
 */
class UsersController extends Controller
{
    public function __construct(private readonly TenantContext $context) {}

    public function index(Request $request): Response
    {
        $tenant = $this->tenant();
        /** @var User $me */
        $me = $request->user();

        $users = $tenant->users()
            ->with('roles')
            ->orderBy('name')
            ->get()
            ->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->getRoleNames()->first(),
                'status' => $user->status->value,
                'email_verified' => $user->email_verified_at !== null,
                'last_login_at' => $user->last_login_at?->toIso8601String(),
                'is_me' => $user->is($me),
            ]);

        $invitations = Invitation::query()
            ->pending()
            ->with('inviter')
            ->latest()
            ->get()
            ->map(fn (Invitation $invitation): array => [
                'id' => $invitation->id,
                'email' => $invitation->email,
                'role' => $invitation->role,
                'invited_by' => $invitation->inviter?->name,
                'expires_at' => $invitation->expires_at->toIso8601String(),
                'expired' => $invitation->isExpired(),
            ]);

        return Inertia::render('settings/Users', [
            'users' => $users,
            'invitations' => $invitations,
            'roles' => collect(Roles::labels())->map(fn (string $label, string $value) => compact('value', 'label'))->values(),
            'can' => [
                'invite' => $me->can('users.invite'),
                'manage' => $me->can('users.manage'),
            ],
        ]);
    }

    public function updateRole(Request $request, User $user): RedirectResponse
    {
        $this->ensureSameCompany($user);
        $this->ensureNotSelf($request, $user, 'role');

        $data = $request->validate(['role' => ['required', 'string', Rule::in(Roles::all())]]);

        if ($data['role'] !== Roles::ORG_ADMIN) {
            $this->ensureNotLastOrgAdmin($user, 'role');
        }

        $user->syncRoles([$data['role']]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Role updated for :name.', ['name' => $user->name])]);

        return to_route('users.index');
    }

    public function updateStatus(Request $request, User $user): RedirectResponse
    {
        $this->ensureSameCompany($user);
        $this->ensureNotSelf($request, $user, 'status');

        $data = $request->validate(['status' => ['required', Rule::enum(UserStatus::class)]]);
        $status = UserStatus::from($data['status']);

        if ($status === UserStatus::Disabled) {
            $this->ensureNotLastOrgAdmin($user, 'status');
        }

        $user->forceFill(['status' => $status])->save();

        $message = $status === UserStatus::Disabled ? ':name has been disabled.' : ':name has been re-enabled.';
        Inertia::flash('toast', ['type' => 'success', 'message' => __($message, ['name' => $user->name])]);

        return to_route('users.index');
    }

    private function tenant(): Tenant
    {
        $tenant = $this->context->get();
        abort_if($tenant === null, 404);

        return $tenant;
    }

    /**
     * Users are not globally scoped, so route-model binding could load another company's user.
     * Respond 404 (not 403) so we don't even reveal that the user exists.
     */
    private function ensureSameCompany(User $user): void
    {
        abort_unless($user->tenant_id !== null && $user->tenant_id === $this->context->id(), 404);
    }

    private function ensureNotSelf(Request $request, User $user, string $field): void
    {
        if ($user->is($request->user())) {
            throw ValidationException::withMessages([$field => __('You cannot change your own :field.', ['field' => $field])]);
        }
    }

    /**
     * Refuse to demote or disable the company's only *active* Org Admin.
     */
    private function ensureNotLastOrgAdmin(User $user, string $field): void
    {
        if (! $user->isActive() || ! $user->hasRole(Roles::ORG_ADMIN)) {
            return;
        }

        $otherActiveAdmins = $this->tenant()->users()
            ->whereKeyNot($user->id)
            ->where('status', UserStatus::Active->value)
            ->role(Roles::ORG_ADMIN)
            ->exists();

        if (! $otherActiveAdmins) {
            throw ValidationException::withMessages([$field => __('A company must keep at least one active Org Admin.')]);
        }
    }
}
