<?php

namespace App\Exceptions\Access;

use Illuminate\Auth\Access\AuthorizationException;

/**
 * An actor tried to grant, assign or manage more access than they hold themselves
 * (ADR-0013). Rendered as 403 like any authorization failure.
 */
final class PrivilegeEscalation extends AuthorizationException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
