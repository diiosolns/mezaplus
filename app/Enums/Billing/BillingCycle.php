<?php

namespace App\Enums\Billing;

/** Billing cycles. Only monthly is offered now; the schema allows more (ADR-0014). */
enum BillingCycle: string
{
    case Monthly = 'monthly';

    public function months(): int
    {
        return match ($this) {
            self::Monthly => 1,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Monthly => __('Monthly'),
        };
    }
}
