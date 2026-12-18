<?php

namespace Tests\Feature\Tenancy;

use App\Domain\Tenancy\Exceptions\MissingTenantContext;
use App\Domain\Tenancy\Models\Invitation;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The core promise: a company can never see another company's data.
 * Every new tenant-owned model should get a test like these.
 */
class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function context(): TenantContext
    {
        return app(TenantContext::class);
    }

    public function test_queries_only_return_the_current_companys_records()
    {
        [$a, $b] = Tenant::factory()->count(2)->create();
        Invitation::factory()->count(2)->for($a)->create();
        Invitation::factory()->count(3)->for($b)->create();

        $this->assertSame(2, $this->context()->runAs($a, fn () => Invitation::count()));
        $this->assertSame(3, $this->context()->runAs($b, fn () => Invitation::count()));
    }

    public function test_a_record_from_another_company_cannot_be_found_by_id()
    {
        [$a, $b] = Tenant::factory()->count(2)->create();
        $foreign = Invitation::factory()->for($b)->create();

        $found = $this->context()->runAs($a, fn () => Invitation::find($foreign->id));

        $this->assertNull($found);
    }

    public function test_without_a_current_company_queries_return_nothing()
    {
        Invitation::factory()->count(3)->create();

        $this->assertFalse($this->context()->check());
        $this->assertSame(0, Invitation::count());
    }

    public function test_creating_fills_in_the_current_company()
    {
        $tenant = Tenant::factory()->create();

        $invitation = $this->context()->runAs($tenant, fn () => Invitation::create([
            'email' => 'new@example.com',
            'role' => 'hr-admin',
            'token_hash' => Invitation::hashToken('x'),
            'expires_at' => now()->addDay(),
        ]));

        $this->assertSame($tenant->id, $invitation->tenant_id);
    }

    public function test_creating_without_a_current_company_fails_loudly()
    {
        $this->expectException(MissingTenantContext::class);

        Invitation::create([
            'email' => 'new@example.com',
            'role' => 'hr-admin',
            'token_hash' => Invitation::hashToken('x'),
            'expires_at' => now()->addDay(),
        ]);
    }

    public function test_run_as_restores_the_previous_company()
    {
        [$a, $b] = Tenant::factory()->count(2)->create();
        $this->context()->set($a);

        $this->context()->runAs($b, fn () => $this->assertSame($b->id, $this->context()->id()));

        $this->assertSame($a->id, $this->context()->id());
    }
}
