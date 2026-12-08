<?php

namespace App\Enums\Loyalty;

/** loyalty_accounts.status: closed when the customer is erased (ADR-0020 §18). */
enum AccountStatus: string
{
    case Active = 'active';
    case Closed = 'closed';

    public function label(): string
    {
        return $this === self::Active ? __('Active') : __('Closed');
    }
}
