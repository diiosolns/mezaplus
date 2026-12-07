<?php

namespace App\Exceptions\Restaurant;

use RuntimeException;

/** A restaurant configuration rule was broken; the message is shown to the user. */
class RestaurantRuleViolation extends RuntimeException
{
    public function __construct(string $message, public readonly ?string $field = null)
    {
        parent::__construct($message);
    }
}
