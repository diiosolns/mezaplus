<?php

namespace App\Enums\Billing;

enum InvoiceType: string
{
    /** First paid period (e.g. a platform-created restaurant that starts active). */
    case Initial = 'initial';
    /** Next period of the current (or scheduled) plan. */
    case Renewal = 'renewal';
    /** Move to a higher plan; the plan switches when paid. */
    case Upgrade = 'upgrade';

    public function label(): string
    {
        return match ($this) {
            self::Initial => __('Subscription'),
            self::Renewal => __('Renewal'),
            self::Upgrade => __('Plan upgrade'),
        };
    }
}
