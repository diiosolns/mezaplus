<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Access\PlatformAccessService;
use Illuminate\Console\Command;

/**
 * One-off upgrade step from the Phase 01 email allow-list (ADR-0005, superseded by
 * ADR-0010): grants the platform Owner role to existing users listed in
 * MEZAPLUS_PLATFORM_OWNER_EMAILS. The allow-list is no longer a live access check;
 * after running this, the variable can be removed.
 */
class BootstrapPlatformOwners extends Command
{
    protected $signature = 'mezaplus:platform:bootstrap-owners';

    protected $description = 'Grant the platform Owner role to users listed in MEZAPLUS_PLATFORM_OWNER_EMAILS (one-off upgrade)';

    public function handle(PlatformAccessService $platform): int
    {
        $emails = (array) config('mezaplus.platform_owner_emails', []);

        if ($emails === []) {
            $this->info('MEZAPLUS_PLATFORM_OWNER_EMAILS is empty: nothing to do.');

            return self::SUCCESS;
        }

        foreach ($emails as $email) {
            $user = User::query()->where('email', $email)->first();

            if ($user === null) {
                $this->warn("Skipped {$email}: no such user.");

                continue;
            }

            $platform->grantRole($user, 'owner');
            $this->info("Granted owner to {$email}.");
        }

        return self::SUCCESS;
    }
}
