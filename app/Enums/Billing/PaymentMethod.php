<?php

namespace App\Enums\Billing;

/** How a manual payment was made (outside MezaPlus; no gateway — ADR-0014). */
enum PaymentMethod: string
{
    case BankTransfer = 'bank_transfer';
    case MobileMoney = 'mobile_money';
    case Cash = 'cash';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::BankTransfer => __('Bank transfer'),
            self::MobileMoney => __('Mobile money'),
            self::Cash => __('Cash'),
            self::Other => __('Other'),
        };
    }
}
