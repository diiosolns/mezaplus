<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Access\TwoFactorService;
use Illuminate\Console\Command;

/**
 * Turn off two-step sign-in for one account from the server (ADR-0022 §1). Use only when no platform
 * owner can do it on /platform/users, e.g. the only owner lost their phone and recovery codes. Check
 * the person's identity offline first. The reset is written to the audit log.
 */
class TwoFactorReset extends Command
{
    protected $signature = 'mezaplus:two-factor:reset
        {email : The account\'s email address}
        {--reason= : Why the reset is needed (recorded in the audit log)}';

    protected $description = 'Turn off two-step sign-in for an account (last resort; audited)';

    public function handle(TwoFactorService $twoFactor): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        $user = User::query()->where('email', $email)->first();
        if ($user === null) {
            $this->error('No account uses that email address.');

            return self::FAILURE;
        }
        if (! $twoFactor->enabled($user)) {
            $this->info('Two-step sign-in is not turned on for this account; nothing changed.');

            return self::SUCCESS;
        }

        $reason = trim((string) $this->option('reason'));
        if (mb_strlen($reason) < 5) {
            $this->error('Give a reason with --reason="..." (at least 5 characters); it is recorded in the audit log.');

            return self::FAILURE;
        }
        if ($this->input->isInteractive() && ! $this->confirm("Turn off two-step sign-in for {$email}?", false)) {
            $this->info('Nothing changed.');

            return self::SUCCESS;
        }

        $twoFactor->resetFromConsole($user, mb_substr($reason, 0, 500));
        $this->info("Two-step sign-in is off for {$email}. Platform users must set it up again at their next sign-in.");

        return self::SUCCESS;
    }
}
