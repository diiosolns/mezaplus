<?php

namespace App\Exceptions\Loyalty;

use RuntimeException;

/**
 * A loyalty action cannot be done (ADR-0020). $reason is a stable code for APIs and tests; the
 * message is safe to show to the member or staff; $field names the form field when there is one.
 */
class LoyaltyRejected extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message, public readonly ?string $field = null)
    {
        parent::__construct($message);
    }
}
