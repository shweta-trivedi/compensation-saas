<?php

namespace Tests\Feature\Auth;

use App\Domain\Tenancy\Authorization\Roles;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Features;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::registration());
    }

    /**
     * @return array<string, string>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'company_name' => 'Acme Ltd',
            'country_code' => 'GB',
            'default_currency' => 'GBP',
            'timezone' => 'Europe/London',
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            ...$overrides,
        ];
    }

    public function test_registration_screen_can_be_rendered()
    {
        $response = $this->get(route('register'));

        $response->assertOk();
    }

    public function test_new_users_can_register()
    {
        $response = $this->post(route('register.store'), $this->payload());

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_registration_creates_company_with_user_as_org_admin()
    {
        $this->post(route('register.store'), $this->payload());

        $tenant = Tenant::sole();
        $user = User::sole();

        $this->assertSame('Acme Ltd', $tenant->name);
        $this->assertSame('acme-ltd', $tenant->slug);
        $this->assertSame('GB', $tenant->country_code);
        $this->assertSame('GBP', $tenant->default_currency);
        $this->assertSame(TenantStatus::Trial, $tenant->status);
        $this->assertTrue($tenant->trial_ends_at->isFuture());

        $this->assertSame($tenant->id, $user->tenant_id);
        $this->assertFalse($user->is_super_admin);

        setPermissionsTeamId($tenant->id);
        $this->assertTrue($user->hasRole(Roles::ORG_ADMIN));
    }

    public function test_company_slugs_are_unique()
    {
        $this->post(route('register.store'), $this->payload());
        auth()->logout();
        $this->post(route('register.store'), $this->payload(['email' => 'other@example.com']));

        $this->assertSame(['acme-ltd', 'acme-ltd-2'], Tenant::orderBy('id')->pluck('slug')->all());
    }

    public function test_company_details_are_required()
    {
        $response = $this->post(route('register.store'), $this->payload([
            'company_name' => '',
            'country_code' => 'XX',
            'default_currency' => 'ABC',
            'timezone' => 'Not/AZone',
        ]));

        $response->assertSessionHasErrors(['company_name', 'country_code', 'default_currency', 'timezone']);
        $this->assertGuest();
        $this->assertSame(0, Tenant::count());
        $this->assertSame(0, User::count());
    }
}
