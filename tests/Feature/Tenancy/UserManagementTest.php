<?php

namespace Tests\Feature\Tenancy;

use App\Domain\Tenancy\Authorization\Roles;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private function admin(?Tenant $tenant = null): User
    {
        return User::factory()->for($tenant ?? Tenant::factory())->withRole(Roles::ORG_ADMIN)->create();
    }

    public function test_org_admin_sees_only_their_own_companys_users()
    {
        $admin = $this->admin();
        $colleague = User::factory()->for($admin->tenant)->withRole(Roles::HR_ADMIN)->create();
        $stranger = User::factory()->withRole(Roles::ORG_ADMIN)->create();

        $this->actingAs($admin)
            ->get(route('users.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/Users')
                ->has('users', 2)
                ->where('can.invite', true)
                ->where('can.manage', true));

        $emails = collect($this->get(route('users.index'))->inertiaProps('users'))->pluck('email');
        $this->assertContains($colleague->email, $emails);
        $this->assertNotContains($stranger->email, $emails);
    }

    public function test_roles_without_permission_cannot_open_company_admin_pages()
    {
        $manager = User::factory()->withRole(Roles::DEPT_MANAGER)->create();

        $this->actingAs($manager)->get(route('users.index'))->assertForbidden();
        $this->actingAs($manager)->get(route('company.edit'))->assertForbidden();
    }

    public function test_org_admin_can_change_a_users_role()
    {
        $admin = $this->admin();
        $user = User::factory()->for($admin->tenant)->withRole(Roles::EXEC_VIEWER)->create();

        $this->actingAs($admin)
            ->patch(route('users.role.update', $user), ['role' => Roles::FINANCE_APPROVER])
            ->assertRedirect(route('users.index'));

        setPermissionsTeamId($admin->tenant_id);
        $this->assertSame([Roles::FINANCE_APPROVER], $user->fresh()->getRoleNames()->all());
    }

    public function test_org_admin_cannot_touch_users_of_another_company()
    {
        $admin = $this->admin();
        $stranger = User::factory()->withRole(Roles::HR_ADMIN)->create();

        $this->actingAs($admin)
            ->patch(route('users.role.update', $stranger), ['role' => Roles::EXEC_VIEWER])
            ->assertNotFound();
        $this->actingAs($admin)
            ->patch(route('users.status.update', $stranger), ['status' => 'disabled'])
            ->assertNotFound();

        $this->assertTrue($stranger->fresh()->isActive());
    }

    public function test_org_admin_can_disable_and_re_enable_a_user()
    {
        $admin = $this->admin();
        $user = User::factory()->for($admin->tenant)->withRole(Roles::HR_ADMIN)->create();

        $this->actingAs($admin)->patch(route('users.status.update', $user), ['status' => 'disabled']);
        $this->assertSame(UserStatus::Disabled, $user->fresh()->status);

        $this->actingAs($admin)->patch(route('users.status.update', $user), ['status' => 'active']);
        $this->assertSame(UserStatus::Active, $user->fresh()->status);
    }

    public function test_users_cannot_change_their_own_role_or_status()
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->patch(route('users.role.update', $admin), ['role' => Roles::EXEC_VIEWER])
            ->assertSessionHasErrors('role');
        $this->actingAs($admin)
            ->patch(route('users.status.update', $admin), ['status' => 'disabled'])
            ->assertSessionHasErrors('status');
    }

    public function test_the_only_active_org_admin_cannot_be_demoted_or_disabled()
    {
        $admin = $this->admin();
        // An HR admin who was additionally granted user management directly.
        $hr = User::factory()->for($admin->tenant)->withRole(Roles::HR_ADMIN)->create();
        setPermissionsTeamId($admin->tenant_id);
        $hr->givePermissionTo('users.manage');

        $this->actingAs($hr)
            ->patch(route('users.role.update', $admin), ['role' => Roles::HR_ADMIN])
            ->assertSessionHasErrors('role');
        $this->actingAs($hr)
            ->patch(route('users.status.update', $admin), ['status' => 'disabled'])
            ->assertSessionHasErrors('status');

        setPermissionsTeamId($admin->tenant_id);
        $this->assertTrue($admin->fresh()->hasRole(Roles::ORG_ADMIN));
        $this->assertTrue($admin->fresh()->isActive());
    }

    public function test_an_org_admin_can_be_disabled_when_another_admin_remains()
    {
        $admin = $this->admin();
        $second = User::factory()->for($admin->tenant)->withRole(Roles::ORG_ADMIN)->create();

        $this->actingAs($admin)
            ->patch(route('users.status.update', $second), ['status' => 'disabled'])
            ->assertSessionDoesntHaveErrors();

        $this->assertFalse($second->fresh()->isActive());
    }

    public function test_the_only_org_admin_cannot_delete_their_account()
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertSessionHasErrors('password');

        $this->assertNotNull($admin->fresh());
    }

    public function test_org_admin_can_update_company_details()
    {
        $admin = $this->admin();

        $this->actingAs($admin)->patch(route('company.update'), [
            'name' => 'Renamed Co',
            'country_code' => 'AU',
            'default_currency' => 'AUD',
            'timezone' => 'Australia/Sydney',
        ])->assertRedirect(route('company.edit'));

        $this->assertSame('Renamed Co', $admin->tenant->fresh()->name);
        $this->assertSame('AUD', $admin->tenant->fresh()->default_currency);
        // No format chosen yet: the country's usual one.
        $this->assertSame('en-AU', $admin->tenant->fresh()->locale());
    }

    public function test_company_chooses_its_number_and_date_format()
    {
        $admin = $this->admin();

        $this->actingAs($admin)->patch(route('company.update'), [
            'name' => 'Format Co',
            'country_code' => 'IN',
            'default_currency' => 'INR',
            'timezone' => 'Asia/Kolkata',
            'locale' => 'en-US',
        ])->assertRedirect(route('company.edit'));

        $tenant = $admin->tenant->fresh();
        $this->assertSame('en-US', $tenant->locale());

        // Every page gets it, so all screens format the same way.
        $this->actingAs($admin)->get(route('company.edit'))
            ->assertInertia(fn ($page) => $page
                ->where('auth.tenant.locale', 'en-US')
                ->where('company.locale', 'en-US'));

        $this->actingAs($admin)->patch(route('company.update'), [
            'name' => 'Format Co',
            'country_code' => 'IN',
            'default_currency' => 'INR',
            'timezone' => 'Asia/Kolkata',
            'locale' => 'xx-XX',
        ])->assertSessionHasErrors('locale');
    }
}
