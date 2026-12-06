<?php

namespace App\Services\Access;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Creates user accounts from trusted operator input (console). Public self-registration
 * arrives with tenant onboarding in Phase 02.
 */
class UserProvisioningService
{
    public function createVerifiedUser(string $name, string $email, string $plainPassword, ?string $phone = null): User
    {
        return DB::transaction(function () use ($name, $email, $plainPassword, $phone): User {
            $user = new User([
                'name' => $name,
                'email' => strtolower($email),
                'phone' => $phone,
                'password' => $plainPassword,
            ]);
            $user->forceFill(['email_verified_at' => now()]);
            $user->save();

            return $user;
        });
    }
}
