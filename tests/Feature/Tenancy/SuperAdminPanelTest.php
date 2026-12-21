<?php

namespace Tests\Feature\Tenancy;

use App\Domain\Tenancy\Authorization\Roles;
use App\Filament\Resources\Tenants\Pages\ManageTenants;
use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SuperAdminPanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_open_the_admin_panel_pages()
    {
        $admin = User::factory()->superAdmin()->create();

        $this->actingAs($admin)->get('/admin')->assertOk();
        $this->actingAs($admin)->get('/admin/users')->assertOk();
        $this->actingAs($admin)->get('/admin/tenants')->assertOk();
    }

    public function test_company_users_cannot_open_the_admin_panel()
    {
        $orgAdmin = User::factory()->withRole(Roles::ORG_ADMIN)->create();

        $this->actingAs($orgAdmin)->get('/admin')->assertForbidden();
        $this->actingAs($orgAdmin)->get('/admin/users')->assertForbidden();
    }

    public function test_guests_are_sent_to_the_admin_login()
    {
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_user_list_shows_users_from_every_company()
    {
        $admin = User::factory()->superAdmin()->create();
        $users = User::factory()->count(3)->withRole(Roles::HR_ADMIN)->create();

        $this->actingAs($admin);
        Filament::setCurrentPanel('admin');

        Livewire::test(ManageUsers::class)
            ->assertCanSeeTableRecords($users)
            ->assertCanSeeTableRecords([$admin]);
    }

    public function test_company_list_shows_all_companies()
    {
        $admin = User::factory()->superAdmin()->create();
        $users = User::factory()->count(2)->create();

        $this->actingAs($admin);
        Filament::setCurrentPanel('admin');

        Livewire::test(ManageTenants::class)
            ->assertCanSeeTableRecords($users->map->tenant);
    }

    public function test_super_admin_can_disable_a_user_from_the_panel()
    {
        $admin = User::factory()->superAdmin()->create();
        $user = User::factory()->create();

        $this->actingAs($admin);
        Filament::setCurrentPanel('admin');

        Livewire::test(ManageUsers::class)->callTableAction('disable', $user);

        $this->assertFalse($user->fresh()->isActive());
    }

    public function test_a_super_admin_without_a_company_is_sent_to_the_back_office_from_company_pages()
    {
        $admin = User::factory()->superAdmin()->create();

        $this->actingAs($admin)->get(route('dashboard'))->assertRedirect('/admin');
        $this->actingAs($admin)->get(route('imports.index'))->assertRedirect('/admin');
        $this->actingAs($admin)->get(route('employees.index'))->assertRedirect('/admin');
        $this->actingAs($admin)->get(route('profile.edit'))->assertOk();
    }
}
