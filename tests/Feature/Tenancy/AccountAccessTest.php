<?php

namespace Tests\Feature\Tenancy;

use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantStatus;
use App\Domain\Tenancy\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_disabled_users_cannot_log_in()
    {
        $user = User::factory()->disabled()->create();

        $response = $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_users_of_a_suspended_company_cannot_log_in()
    {
        $user = User::factory()->for(Tenant::factory()->suspended())->create();

        $response = $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_login_records_last_login_time()
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

        $this->assertAuthenticated();
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_a_user_disabled_mid_session_is_logged_out_on_next_request()
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('dashboard'))->assertOk();

        $user->forceFill(['status' => UserStatus::Disabled])->save();

        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_suspending_a_company_logs_out_its_users()
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('dashboard'))->assertOk();

        $user->tenant->update(['status' => TenantStatus::Suspended]);

        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_a_user_without_a_company_is_logged_out()
    {
        $user = User::factory()->create(['tenant_id' => null]);

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_super_admins_without_a_company_stay_logged_in_and_go_to_the_back_office()
    {
        $admin = User::factory()->superAdmin()->create();

        $this->actingAs($admin)->get(route('dashboard'))->assertRedirect('/admin');
        $this->assertAuthenticatedAs($admin);
    }
}
