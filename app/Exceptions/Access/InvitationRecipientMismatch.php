<?php

namespace App\Exceptions\Access;

use RuntimeException;

/** The signed-in account is not the invited email address. */
final class InvitationRecipientMismatch extends RuntimeException
{
    public function __construct(string $message = '')
    {
        parent::__construct($message !== '' ? $message : __('This invitation was sent to a different email address.'));
    }
}
