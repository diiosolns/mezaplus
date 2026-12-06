<?php

namespace App\Support;

use App\Models\User;

/**
 * Interim platform authorization (ADR-0005): a verified, active user whose email is in
 * config('mezaplus.platform_owner_emails'). Phase 03 replaces this with platform roles
 * and permissions; callers use the `platform.*` gates, not this class, so only the gate
 * definitions change.
 */
final class PlatformAccess
{
    public static function isPlatformOwner(?User $user): bool
    {
        if ($user === null || ! $user->isActive() || ! $user->hasVerifiedEmail()) {
            return false;
        }

        $owners = (array) config('mezaplus.platform_owner_emails', []);

        return in_array(strtolower($user->email), $owners, true);
    }
}
