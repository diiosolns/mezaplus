<?php

namespace App\Exceptions\Domain;

use RuntimeException;

final class AuthenticationFailed extends RuntimeException
{
    public int $retryAfter = 0;

    public static function invalidCredentials(): self
    {
        return new self('auth.failed');
    }

    public static function throttled(int $seconds): self
    {
        $e = new self('auth.throttle');
        $e->retryAfter = $seconds;

        return $e;
    }

    public static function inactive(): self
    {
        return new self('auth.inactive');
    }
}
