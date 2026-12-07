<?php

namespace App\Exceptions\Access;

use RuntimeException;

/** Invitations can be re-sent a limited number of times, not more than once a minute. */
final class InvitationResendLimited extends RuntimeException
{
    public function __construct(string $message = '')
    {
        parent::__construct($message !== '' ? $message : __('This invitation was sent too recently or too many times.'));
    }
}
