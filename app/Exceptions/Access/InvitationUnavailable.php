<?php

namespace App\Exceptions\Access;

use RuntimeException;

/** The invitation is invalid, expired, already used, revoked, or its restaurant is unavailable. */
final class InvitationUnavailable extends RuntimeException
{
    public function __construct(string $message = '')
    {
        parent::__construct($message !== '' ? $message : __('This invitation is no longer valid.'));
    }
}
