<?php

namespace App\Console\Commands;

use App\Exceptions\Domain\LastPlatformOwner;
use App\Models\User;
use App\Services\Access\PlatformAccessService;
use App\Support\Access\PermissionCatalog;
use Illuminate\Console\Command;

/**
 * Grant or revoke a platform role for an existing user (ADR-0010). Until a platform users
 * screen exists this is how platform access is managed.
 */
class PlatformRole extends Command
{
    protected $signature = 'mezaplus:platform:role
        {action : grant or revoke}
        {email : The user\'s email address}
        {role=owner : owner, administrator or support}';

    protected $description = 'Grant or revoke a platform role (owner, administrator, support)';

    public function handle(PlatformAccessService $platform): int
    {
        $action = (string) $this->argument('action');
        $role = (string) $this->argument('role');
        $email = strtolower(trim((string) $this->argument('email')));

        if (! in_array($action, ['grant', 'revoke'], true)) {
            $this->error('Action must be "grant" or "revoke".');

            return self::FAILURE;
        }

        if (! array_key_exists($role, PermissionCatalog::platformRoles())) {
            $this->error('Unknown role. Use one of: '.implode(', ', array_keys(PermissionCatalog::platformRoles())).'.');

            return self::FAILURE;
        }

        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->error('No user with that email address.');

            return self::FAILURE;
        }

        if ($action === 'grant') {
            $platform->grantRole($user, $role);
            $this->info("Granted \"{$role}\" to {$user->email}.");

            if (! $user->hasVerifiedEmail() || ! $user->isActive()) {
                $this->warn('The user must be active and have a verified email address before platform access applies.');
            }
        } else {
            try {
                $platform->revokeRole($user, $role);
            } catch (LastPlatformOwner $e) {
                $this->error($e->getMessage().' Grant the owner role to someone else first.');

                return self::FAILURE;
            }
            $this->info("Revoked \"{$role}\" from {$user->email}.");
        }

        return self::SUCCESS;
    }
}
