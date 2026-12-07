<?php

/*
| Subscription billing (SRS §11.3, §13; ADR-0014). Durations are applied when a period,
| trial or grace starts; changing them affects later periods only.
*/

return [
    // Default currency for plans and invoices (prices are stored per currency).
    'currency' => 'TZS',

    // Plan selected by default on the registration form and for existing restaurants.
    'default_plan' => env('BILLING_DEFAULT_PLAN', 'business'),

    // Trial length for new plans (each plan stores its own trial_days).
    'trial_days' => (int) env('BILLING_TRIAL_DAYS', 14),

    // Days after the period end during which everything keeps working (with a warning)
    // and the public menu stays visible. Cancelled subscriptions get no grace.
    'grace_days' => (int) env('BILLING_GRACE_DAYS', 7),

    // The renewal invoice is issued this many days before the period ends.
    'renewal_invoice_days' => (int) env('BILLING_RENEWAL_INVOICE_DAYS', 7),

    // Invoices are due this many days after they are issued.
    'invoice_due_days' => (int) env('BILLING_INVOICE_DUE_DAYS', 7),

    // Reminder emails to the owner, in days before the period ends.
    'reminder_days' => [7, 3, 1],

    // Tax rate in percent applied on top of plan prices (0 = prices are final).
    'tax_rate' => (string) env('BILLING_TAX_RATE', '0'),

    // Invoice numbers: PREFIX-YEAR-000001, one global sequence.
    'invoice_prefix' => env('BILLING_INVOICE_PREFIX', 'MP'),

    // What a restricted (unpaid after grace) restaurant keeps (ADR-0014). Read by the
    // public menu (Phase 07), coupons (Phase 08) and loyalty (Phase 10).
    'restricted' => [
        'public_menu_during_grace' => true,
        'public_menu_when_restricted' => false,
        'redeem_issued_vouchers' => true,
    ],
];
