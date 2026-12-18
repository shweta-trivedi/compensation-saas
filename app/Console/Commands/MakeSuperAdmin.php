<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Grant (or revoke) platform super-admin access to the /admin back office.
 *
 *   php artisan app:super-admin you@example.com          promote an existing user, or create a new one
 *   php artisan app:super-admin you@example.com --revoke remove super-admin access
 */
#[Signature('app:super-admin {email : Email of the user} {--revoke : Remove super-admin access instead}')]
#[Description('Grant or revoke super-admin (back office) access')]
class MakeSuperAdmin extends Command
{
    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $user = User::query()->whereRaw('lower(email) = ?', [$email])->first();

        if ($this->option('revoke')) {
            if (! $user) {
                $this->error("No user found with email {$email}.");

                return self::FAILURE;
            }

            $user->forceFill(['is_super_admin' => false])->save();
            $this->info("Super-admin access removed from {$email}.");

            return self::SUCCESS;
        }

        if ($user) {
            $user->forceFill(['is_super_admin' => true])->save();
            $this->info("{$email} is now a super admin. Log in at ".url('/admin'));

            return self::SUCCESS;
        }

        if (! $this->input->isInteractive()) {
            $this->error("No user found with email {$email}. Run interactively to create one.");

            return self::FAILURE;
        }

        $user = new User([
            'name' => text('Name', required: true),
            'email' => $email,
            'password' => password('Password', required: true, validate: fn (string $v) => strlen($v) < 12 ? 'Use at least 12 characters.' : null),
        ]);
        $user->forceFill([
            'tenant_id' => null,
            'is_super_admin' => true,
            'email_verified_at' => now(),
        ])->save();

        $this->info("Super admin {$email} created. Log in at ".url('/admin'));

        return self::SUCCESS;
    }
}
