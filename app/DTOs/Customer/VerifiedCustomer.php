<?php

namespace App\DTOs\Customer;

use App\Enums\Customer\VerificationChannel;
use App\Models\Customer\Customer;

/** The outcome of a successful verification: the customer and whether they just registered. */
final class VerifiedCustomer
{
    public function __construct(
        public readonly Customer $customer,
        public readonly bool $isNew,
        public readonly VerificationChannel $channel,
    ) {}
}
