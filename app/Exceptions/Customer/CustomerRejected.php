<?php

namespace App\Exceptions\Customer;

use RuntimeException;

/**
 * A customer action cannot be done (ADR-0019). $reason is a stable code for APIs and tests; the
 * message is safe to show to the customer or staff and never says whether an account exists.
 */
class CustomerRejected extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message, public readonly ?string $field = null)
    {
        parent::__construct($message);
    }
}
