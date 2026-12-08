<?php

namespace App\DTOs\Customer;

use App\Models\Customer\CustomerVerificationChallenge;

/** A verification challenge and the browser binding secret (kept only in an HttpOnly cookie). */
final class IssuedChallenge
{
    public function __construct(
        public readonly CustomerVerificationChallenge $challenge,
        #[\SensitiveParameter] public readonly string $binding,
    ) {}
}
