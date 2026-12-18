<?php

namespace Tests\Feature\Tenancy;

use App\Domain\Tenancy\Authorization\Roles;
use App\Domain\Tenancy\Models\Invitation;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Notifications\InvitationNotification;
use App\Domain\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InvitationTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->withRole(Roles::ORG_ADMIN)->create();
    }

    public function test_org_admin_can_invite_a_user_and_an_email_is_sent()
    {
        Notification::fake();
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('invitations.store'), ['email' => 'New.Person@Example.com', 'role' => Roles::HR_ADMIN])
            ->assertRedirect(route('users.index'));

        $invitation = app(TenantContext::class)->runAs($admin->tenant, fn () => Invitation::sole());
        $this->assertSame('new.person@example.com', $invitation->email);
        $this->assertSame(Roles::HR_ADMIN, $invitation->role);
        $this->assertSame($admin->tenant_id, $invitation->tenant_id);
        $this->assertTrue($invitation->expires_at->isFuture());

        Notification::assertSentTo(
            new AnonymousNotifiable,
            InvitationNotification::class,
            fn ($notification, $channels, $notifiable) => $notifiable->routes['mail'] === 'new.person@example.com',
        );
    }

    public function test_the_raw_token_is_never_stored()
    {
        Notification::fake();
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('invitations.store'), ['email' => 'x@example.com', 'role' => Roles::HR_ADMIN]);

        $token = null;
        Notification::assertSentTo(new AnonymousNotifiable, InvitationNotification::class, function ($notification) use (&$token) {
            $url = $notification->toMail(new AnonymousNotifiable)->actionUrl;
            $token = basename(parse_url($url, PHP_URL_PATH));

            return true;
        });

        $stored = Invitation::withoutGlobalScopes()->sole();
        $this->assertNotSame($token, $stored->token_hash);
        $this->assertSame(Invitation::hashToken($token), $stored->token_hash);
    }

    public function test_cannot_invite_an_email_that_already_has_an_account()
    {
        $admin = $this->admin();
        $existing = User::factory()->create();

        $this->actingAs($admin)
            ->post(route('invitations.store'), ['email' => strtoupper($existing->email), 'role' => Roles::HR_ADMIN])
            ->assertSessionHasErrors('email');
    }

    public function test_re_inviting_replaces_the_pending_invitation()
    {
        Notification::fake();
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('invitations.store'), ['email' => 'a@example.com', 'role' => Roles::HR_ADMIN]);
        $this->actingAs($admin)->post(route('invitations.store'), ['email' => 'a@example.com', 'role' => Roles::EXEC_VIEWER]);

        $invitation = app(TenantContext::class)->runAs($admin->tenant, fn () => Invitation::sole());
        $this->assertSame(Roles::EXEC_VIEWER, $invitation->role);
    }

    public function test_users_without_invite_permission_cannot_invite()
    {
        $viewer = User::factory()->withRole(Roles::EXEC_VIEWER)->create();

        $this->actingAs($viewer)
            ->post(route('invitations.store'), ['email' => 'a@example.com', 'role' => Roles::ORG_ADMIN])
            ->assertForbidden();
    }

    public function test_invitation_page_shows_company_and_role()
    {
        $tenant = Tenant::factory()->create(['name' => 'Globex']);
        Invitation::factory()->for($tenant)->withToken('secret-token')->create(['role' => Roles::FINANCE_APPROVER]);

        $this->get(route('invitations.show', 'secret-token'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/AcceptInvitation')
                ->where('invitation.company', 'Globex')
                ->where('invitation.role', 'Finance Approver')
                ->where('error', null));
    }

    public function test_accepting_creates_a_verified_user_in_the_company_with_the_role()
    {
        $tenant = Tenant::factory()->create();
        $invitation = Invitation::factory()->for($tenant)->withToken('secret-token')
            ->create(['email' => 'joiner@example.com', 'role' => Roles::DEPT_MANAGER]);

        $this->post(route('invitations.accept', 'secret-token'), [
            'name' => 'Jo Iner',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect(route('dashboard'));

        $user = User::where('email', 'joiner@example.com')->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame($tenant->id, $user->tenant_id);
        $this->assertNotNull($user->email_verified_at);

        setPermissionsTeamId($tenant->id);
        $this->assertTrue($user->hasRole(Roles::DEPT_MANAGER));
        $this->assertNotNull($invitation->fresh()->accepted_at);
    }

    public function test_expired_invitations_cannot_be_accepted()
    {
        Invitation::factory()->expired()->withToken('old-token')->create();

        $this->get(route('invitations.show', 'old-token'))
            ->assertInertia(fn (Assert $page) => $page->where('invitation', null)->where('error', fn ($e) => str_contains($e, 'expired')));

        $this->post(route('invitations.accept', 'old-token'), [
            'name' => 'X', 'password' => 'password', 'password_confirmation' => 'password',
        ])->assertRedirect(route('invitations.show', 'old-token'));

        $this->assertGuest();
        $this->assertSame(0, User::count());
    }

    public function test_an_invitation_can_only_be_used_once()
    {
        Invitation::factory()->accepted()->withToken('used-token')->create();

        $this->post(route('invitations.accept', 'used-token'), [
            'name' => 'X', 'password' => 'password', 'password_confirmation' => 'password',
        ])->assertRedirect(route('invitations.show', 'used-token'));

        $this->assertGuest();
    }

    public function test_an_invalid_token_shows_an_error()
    {
        $this->get(route('invitations.show', 'does-not-exist'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('invitation', null)->where('error', 'This invitation link is invalid.'));
    }

    public function test_admin_cannot_revoke_another_companys_invitation()
    {
        $admin = $this->admin();
        $foreign = Invitation::factory()->create();

        $this->actingAs($admin)->delete(route('invitations.destroy', $foreign->id))->assertNotFound();

        $this->assertNotNull(Invitation::withoutGlobalScopes()->find($foreign->id));
    }

    public function test_admin_can_revoke_their_own_invitation()
    {
        $admin = $this->admin();
        $invitation = Invitation::factory()->for($admin->tenant)->create();

        $this->actingAs($admin)->delete(route('invitations.destroy', $invitation->id))->assertRedirect(route('users.index'));

        $this->assertNull(Invitation::withoutGlobalScopes()->find($invitation->id));
    }
}
