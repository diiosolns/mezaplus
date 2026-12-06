<?php

namespace App\Services\Access;

use App\Enums\ThemePreference;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ProfileService
{
    /**
     * Updates name, email and phone. Changing the email clears verification and sends
     * a new verification link (after commit) to the new address.
     */
    public function updateInformation(User $user, string $name, string $email, ?string $phone): User
    {
        return DB::transaction(function () use ($user, $name, $email, $phone): User {
            $email = strtolower(trim($email));
            $emailChanged = $email !== $user->email;

            $user->fill(['name' => trim($name), 'email' => $email, 'phone' => $phone === '' ? null : $phone]);

            if ($user->isDirty('phone')) {
                $user->phone_verified_at = null;
            }

            if ($emailChanged) {
                $user->email_verified_at = null;
            }

            $user->save();

            if ($emailChanged) {
                DB::afterCommit(fn () => $user->sendEmailVerificationNotification());
            }

            return $user;
        });
    }

    public function updatePassword(User $user, string $newPassword): void
    {
        $user->forceFill(['password' => $newPassword])->save();
    }

    public function updatePreferences(User $user, string $locale, ThemePreference $theme): void
    {
        $user->forceFill(['locale' => $locale, 'theme' => $theme])->save();
    }
}
