<?php

namespace App\Console\Commands;

use App\Services\Access\PlatformAccessService;
use App\Services\Access\UserProvisioningService;
use App\Support\Access\PermissionCatalog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Creates a platform user account and grants it a platform role (default: owner, ADR-0010).
 * The password is typed by the operator (hidden input) and never stored in code, seeders
 * or logs. Requires the access catalogue (ProductionSeeder).
 */
class CreatePlatformAdmin extends Command
{
    protected $signature = 'mezaplus:create-platform-admin
        {--name= : Full name}
        {--email= : Email address}
        {--role=owner : Platform role: owner, administrator or support}';

    protected $description = 'Create a verified platform administrator account (password entered interactively)';

    public function handle(UserProvisioningService $users, PlatformAccessService $platform): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('This command must be run interactively so the password can be typed securely.');

            return self::FAILURE;
        }

        $name = (string) ($this->option('name') ?: $this->ask('Full name'));
        $email = strtolower(trim((string) ($this->option('email') ?: $this->ask('Email address'))));
        $role = (string) $this->option('role');
        $password = (string) $this->secret('Password (min 10 characters, letters and numbers)');
        $confirmation = (string) $this->secret('Confirm password');

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'role' => $role, 'password' => $password, 'password_confirmation' => $confirmation],
            [
                'role' => ['required', Rule::in(array_keys(PermissionCatalog::platformRoles()))],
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

        $user = DB::transaction(function () use ($users, $platform, $name, $email, $password, $role) {
            $user = $users->createVerifiedUser($name, $email, $password);
            $platform->grantRole($user, $role);

            return $user;
        });

        $this->info("Created user {$user->email} ({$user->public_id}) with the platform role \"{$role}\".");

        return self::SUCCESS;
    }
}
