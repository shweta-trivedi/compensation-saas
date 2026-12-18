<?php

namespace App\Http\Requests\Settings;

use App\Concerns\PasswordValidationRules;
use App\Domain\Tenancy\Authorization\Roles;
use App\Domain\Tenancy\UserStatus;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ProfileDeleteRequest extends FormRequest
{
    use PasswordValidationRules;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'password' => $this->currentPasswordRules(),
        ];
    }

    /**
     * The last active Org Admin cannot delete their account: the company would have no admin.
     *
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $user = $this->user();

                if (! $user instanceof User || $user->tenant === null || ! $user->hasRole(Roles::ORG_ADMIN)) {
                    return;
                }

                $otherAdmins = $user->tenant->users()
                    ->whereKeyNot($user->id)
                    ->where('status', UserStatus::Active->value)
                    ->role(Roles::ORG_ADMIN)
                    ->exists();

                if (! $otherAdmins) {
                    $validator->errors()->add('password', __('You are the only Org Admin. Make someone else an Org Admin before deleting your account.'));
                }
            },
        ];
    }
}
