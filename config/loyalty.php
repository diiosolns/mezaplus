<?php

/*
| Loyalty points, visit stamps and rewards (SRS §06, ADR-0020). Values that the owner approved
| as defaults; restaurants configure earning, bonuses, expiry and rewards per programme.
*/

return [

    // Stamps: at most this many earning visits per customer, branch and day (ADR-0020 §5).
    'stamps_per_branch_per_day' => (int) env('LOYALTY_STAMPS_PER_BRANCH_PER_DAY', 1),

    // Refunded units whose original lot has already expired go into a new lot valid this many
    // days (ADR-0020 §11).
    'refund_lot_days' => (int) env('LOYALTY_REFUND_LOT_DAYS', 30),

    // Reward voucher redemptions can be reversed within this many days (ADR-0020 §12).
    'redemption_reversal_days' => (int) env('LOYALTY_REDEMPTION_REVERSAL_DAYS', 7),

    // Largest single staff adjustment, in units (ADR-0020 §14).
    'max_adjustment' => (int) env('LOYALTY_MAX_ADJUSTMENT', 100000),

    // Expiry job: lots handled per run (the job runs hourly and continues next time).
    'expiry_batch' => (int) env('LOYALTY_EXPIRY_BATCH', 500),

];
