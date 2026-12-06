<?php

namespace App\Console\Commands;

use App\Services\Access\UserProvisioningService;
use App\Support\PlatformAccess;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Creates the first platform administrator account. The password is typed by the operator
 * (hidden input) and never stored in code, seeders or logs.
 */
class CreatePlatformAdmin extends Command
{
    protected $signature = 'mezaplus:create-platform-admin
        {--name= : Full name}
        {--email= : Email address (also add it to MEZAPLUS_PLATFORM_OWNER_EMAILS)}';

    protected $description = 'Create a verified platform administrator account (password entered interactively)';

    public function handle(UserProvisioningService $users): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('This command must be run interactively so the password can be typed securely.');

            return self::FAILURE;
        }

        $name = (string) ($this->option('name') ?: $this->ask('Full name'));
        $email = strtolower(trim((string) ($this->option('email') ?: $this->ask('Email address'))));
        $password = (string) $this->secret('Password (min 10 characters, letters and numbers)');
        $confirmation = (string) $this->secret('Confirm password');

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $password, 'password_confirmation' => $confirmation],
            [
                'name' => ['required', 'string', 'max:120'],
                'email' => ['required', 'email', 'max:191', 'unique:users,email'],
                'password' => ['required', 'confirmed', Password::defaults()],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = $users->createVerifiedUser($name, $email, $password);

        $this->info("Created user {$user->email} ({$user->public_id}).");

        if (! PlatformAccess::isPlatformOwner($user)) {
            $this->warn('Platform access is not enabled for this email yet. Add it to MEZAPLUS_PLATFORM_OWNER_EMAILS in .env, then run: php artisan config:clear (or config:cache).');
        }

        return self::SUCCESS;
    }
}
