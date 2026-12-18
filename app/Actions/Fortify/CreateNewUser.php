<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Domain\Tenancy\Actions\RegisterTenant;
use App\Domain\Tenancy\Countries;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Laravel\Fortify\Contracts\CreatesNewUsers;

/**
 * Sign-up creates a new company plus its first user (Org Admin).
 * People joining an existing company use an invitation instead.
 */
class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    public function __construct(private readonly RegisterTenant $registerTenant) {}

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        /** @var array{name: string, email: string, password: string, company_name: string, country_code: string, default_currency: string, timezone: string} $data */
        $data = Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
            'company_name' => ['required', 'string', 'min:2', 'max:150'],
            'country_code' => ['required', 'string', Rule::in(Countries::codes())],
            'default_currency' => ['required', 'string', Rule::in(Countries::currencies())],
            'timezone' => ['required', 'string', 'timezone:all'],
        ], [], [
            'company_name' => 'company name',
            'country_code' => 'country',
            'default_currency' => 'currency',
        ])->validate();

        return $this->registerTenant->handle(
            company: [
                'company_name' => trim($data['company_name']),
                'country_code' => $data['country_code'],
                'default_currency' => $data['default_currency'],
                'timezone' => $data['timezone'],
            ],
            admin: [
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ],
        );
    }
}
