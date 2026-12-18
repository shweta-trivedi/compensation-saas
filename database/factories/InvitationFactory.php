<?php

namespace Database\Factories;

use App\Domain\Tenancy\Authorization\Roles;
use App\Domain\Tenancy\Models\Invitation;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Invitation>
 */
class InvitationFactory extends Factory
{
    protected $model = Invitation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'email' => fake()->unique()->safeEmail(),
            'role' => Roles::HR_ADMIN,
            'token_hash' => Invitation::hashToken(Str::random(40)),
            'expires_at' => now()->addDays(Invitation::VALID_DAYS),
        ];
    }

    /**
     * Use a known raw token so tests can build the accept link.
     */
    public function withToken(string $token): static
    {
        return $this->state(fn () => ['token_hash' => Invitation::hashToken($token)]);
    }

    public function expired(): static
    {
        return $this->state(fn () => ['expires_at' => now()->subDay()]);
    }

    public function accepted(): static
    {
        return $this->state(fn () => ['accepted_at' => now()->subHour()]);
    }
}
