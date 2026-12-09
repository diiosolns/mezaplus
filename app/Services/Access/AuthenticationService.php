<?php

namespace App\Services\Access;

use App\DTOs\Access\LoginData;
use App\Exceptions\Domain\AuthenticationFailed;
use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Session authentication for staff and platform users.
 *
 * - 5 failed attempts per email+IP per minute, then lockout (SRS §12 throttling).
 * - Inactive (suspended/deactivated) users are refused with a distinct message only
 *   after their password was proven, so the response does not reveal account state
 *   to someone who does not know the password.
 */
class AuthenticationService
{
    public const MAX_ATTEMPTS = 5;

    public const DECAY_SECONDS = 60;

    public function attempt(LoginData $data): User
    {
        $user = $this->verifyCredentials($data);
        $this->login($user, $data->remember);

        return $user;
    }

    /**
     * Checks the password (throttled) without signing in, so the controller can ask for the
     * second step first (ADR-0022 §1). Throws AuthenticationFailed.
     */
    public function verifyCredentials(LoginData $data): User
    {
        $key = $data->throttleKey();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            event(new Lockout(request()));

            throw AuthenticationFailed::throttled(RateLimiter::availableIn($key));
        }

        $guard = Auth::guard('web');

        if (! $guard->validate(['email' => $data->email, 'password' => $data->password])) {
            RateLimiter::hit($key, self::DECAY_SECONDS);

            throw AuthenticationFailed::invalidCredentials();
        }

        /** @var User $user */
        $user = $guard->getLastAttempted();

        if (! $user->isActive()) {
            RateLimiter::hit($key, self::DECAY_SECONDS);

            throw AuthenticationFailed::inactive();
        }

        RateLimiter::clear($key);

        return $user;
    }

    public function login(User $user, bool $remember): void
    {
        Auth::guard('web')->login($user, $remember);
        $user->forceFill(['last_login_at' => now()])->saveQuietly();
    }
}
