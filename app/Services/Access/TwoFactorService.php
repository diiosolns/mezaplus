<?php

namespace App\Services\Access;

use App\Exceptions\Access\OwnershipProtected;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Services\Platform\PlatformUserService;
use App\Services\Qr\QrMatrixEncoder;
use App\Support\Security\Totp;
use Illuminate\Support\Facades\DB;

/**
 * Two-factor sign-in with an authenticator app (SRS §12 "optional owner MFA", ADR-0022 §1).
 *
 * - Any user may enrol; platform users must (config mezaplus.security.two_factor_required_for_platform).
 * - Enrolment: a secret is held in the session until the first code from the app is confirmed;
 *   only then are the encrypted secret and 10 recovery codes stored.
 * - A code is accepted once: the time step is stored under a row lock, so two sign-ins with the
 *   same code at the same moment cannot both pass. Recovery codes are single use.
 * - A platform user with platform.users.manage can reset another user's enrolment (never their
 *   own, never a platform owner's unless they are one); every change is audited.
 */
class TwoFactorService
{
    public const RECOVERY_CODES = 10;

    public function __construct(
        private readonly AuditService $audit,
        private readonly PlatformAccessService $platform,
        private readonly PlatformUserService $platformUsers,
    ) {}

    public function enabled(User $user): bool
    {
        return $user->two_factor_confirmed_at !== null && $user->two_factor_secret !== null;
    }

    /** Platform users must enrol before using /platform (decision 2 of the Phase 12 plan). */
    public function required(User $user): bool
    {
        return (bool) config('mezaplus.security.two_factor_required_for_platform', true)
            && $this->platform->can($user, 'platform.access');
    }

    public function newSecret(): string
    {
        return Totp::newSecret();
    }

    public function provisioningUri(User $user, string $secret): string
    {
        return Totp::uri((string) config('app.name', 'MezaPlus'), $user->email, $secret);
    }

    /** The enrolment QR code as inline SVG (black on white, 4-module quiet zone). */
    public function qrSvg(string $uri): string
    {
        $qr = app(QrMatrixEncoder::class)->encode($uri, false);
        $q = QrMatrixEncoder::QUIET_ZONE;
        $size = $qr['size'] + 2 * $q;
        $path = '';
        foreach (QrMatrixEncoder::runs($qr['modules']) as [$x, $y, $len]) {
            $path .= 'M'.($x + $q).' '.($y + $q).'h'.$len.'v1h-'.$len.'z';
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$size.' '.$size.'" width="220" height="220" role="img" aria-label="'
            .e(__('QR code for your authenticator app')).'" shape-rendering="crispEdges"><rect width="100%" height="100%" fill="#fff"/><path fill="#000" d="'.$path.'"/></svg>';
    }

    /**
     * Confirms enrolment with the first code from the app. Returns the plain recovery codes,
     * shown once; null when the code is wrong.
     *
     * @return list<string>|null
     */
    public function confirm(User $user, string $secret, string $code): ?array
    {
        $step = Totp::verify($secret, $code);
        if ($step === null) {
            return null;
        }
        $codes = $this->newRecoveryCodes();
        DB::transaction(function () use ($user, $secret, $step, $codes): void {
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $locked->forceFill([
                'two_factor_secret' => $secret,
                'two_factor_recovery_codes' => array_map($this->hashCode(...), $codes),
                'two_factor_confirmed_at' => now(),
                'two_factor_last_step' => $step,
            ])->save();
            $this->audit->record('user.two_factor_enabled', $locked, [], tenantId: null, actor: $locked);
        });
        $user->refresh();

        return $codes;
    }

    /**
     * Checks a sign-in code (6 digits) or a recovery code. Atomic: the row is locked, the step
     * or recovery code is consumed in the same transaction.
     */
    public function verifyChallenge(User $user, string $input): bool
    {
        $input = trim($input);

        return DB::transaction(function () use ($user, $input): bool {
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->first();
            if ($locked === null || ! $this->enabled($locked)) {
                return false;
            }

            $digits = preg_replace('/\s+/', '', $input) ?? '';
            if (preg_match('/^\d{6}$/', $digits) === 1) {
                $step = Totp::verify((string) $locked->two_factor_secret, $digits, $locked->two_factor_last_step);
                if ($step === null) {
                    return false;
                }
                $locked->forceFill(['two_factor_last_step' => $step])->save();

                return true;
            }

            $hash = $this->hashCode($input);
            $remaining = (array) $locked->two_factor_recovery_codes;
            $index = null;
            foreach ($remaining as $i => $stored) {
                if (hash_equals((string) $stored, $hash)) {
                    $index = $i;
                }
            }
            if ($index === null) {
                return false;
            }
            unset($remaining[$index]);
            $locked->forceFill(['two_factor_recovery_codes' => array_values($remaining)])->save();
            $this->audit->record('user.two_factor_recovery_code_used', $locked,
                ['remaining' => count($remaining)], tenantId: null, actor: $locked);

            return true;
        });
    }

    public function remainingRecoveryCodes(User $user): int
    {
        return count((array) $user->two_factor_recovery_codes);
    }

    /** @return list<string> new plain codes, shown once */
    public function regenerateRecoveryCodes(User $user): array
    {
        $codes = $this->newRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => array_map($this->hashCode(...), $codes)])->save();
        $this->audit->record('user.two_factor_recovery_codes_regenerated', $user, [], tenantId: null, actor: $user);

        return $codes;
    }

    /** The user turns it off (refused while it is required for them). */
    public function disable(User $user): void
    {
        if ($this->required($user)) {
            throw new OwnershipProtected(__('Two-step sign-in is required for platform accounts and cannot be turned off.'));
        }
        $this->clear($user);
        $this->audit->record('user.two_factor_disabled', $user, [], tenantId: null, actor: $user);
    }

    public function canReset(User $actor, User $target): bool
    {
        if ($actor->id === $target->id || ! $this->platform->can($actor, 'platform.users.manage')) {
            return false;
        }

        return ! $this->platformUsers->isPlatformOwner($target) || $this->platformUsers->isPlatformOwner($actor);
    }

    /** Support reset for a user who lost their phone and recovery codes (identity checked offline). */
    public function reset(User $target, User $actor, string $reason): void
    {
        if (! $this->canReset($actor, $target)) {
            throw new OwnershipProtected(__('You cannot reset two-step sign-in for this account.'));
        }
        $this->clear($target);
        $this->audit->record('platform.user.two_factor_reset', $target, ['reason' => $reason], tenantId: null, actor: $actor);
    }

    /**
     * Last-resort reset from the server's command line (`mezaplus:two-factor:reset`), for when no other
     * platform owner can reset the account (incident-response.md). Recorded as a system action.
     */
    public function resetFromConsole(User $target, string $reason): void
    {
        $this->clear($target);
        $this->audit->record('platform.user.two_factor_reset', $target, ['reason' => $reason, 'via' => 'console'], tenantId: null, actorType: 'system');
    }

    private function clear(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_step' => null,
        ])->save();
    }

    /** @return list<string> */
    private function newRecoveryCodes(): array
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $codes = [];
        for ($i = 0; $i < self::RECOVERY_CODES; $i++) {
            $raw = '';
            for ($j = 0; $j < 10; $j++) {
                $raw .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $codes[] = substr($raw, 0, 5).'-'.substr($raw, 5);
        }

        return $codes;
    }

    private function hashCode(string $code): string
    {
        $normal = strtoupper(str_replace([' ', '-'], '', $code));

        return hash_hmac('sha256', $normal, (string) config('app.key'));
    }
}
