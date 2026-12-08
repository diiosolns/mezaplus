<?php

namespace App\Exceptions\Campaign;

use RuntimeException;

/**
 * A voucher cannot be claimed, validated or redeemed (ADR-0018). $reason is a stable code for
 * APIs and tests; the message is safe to show to staff or customers.
 */
class CouponRejected extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message, public readonly ?string $field = null)
    {
        parent::__construct($message);
    }
}
