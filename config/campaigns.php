<?php

/*
| Promotional campaigns and vouchers (SRS §05, ADR-0018).
*/

return [
    // Signed claim form token lifetime (ADR-0018 §8).
    'claim_token_minutes' => 15,

    // Claims per minute per IP address (rate limiter "offer-claim").
    'claims_per_minute' => (int) env('CAMPAIGN_CLAIMS_PER_MINUTE', 10),

    // Voucher checks per minute per staff member (rate limiter "coupon-check").
    'checks_per_minute' => (int) env('CAMPAIGN_CHECKS_PER_MINUTE', 30),

    // How long after a redemption a manager may reverse it (ADR-0018 §11).
    'reversal_days' => 7,

    // HttpOnly cookies on the public portal: the claim binding nonce and this browser's vouchers.
    'claim_cookie' => 'mezaplus_claim',
    'vouchers_cookie' => 'mezaplus_vouchers',
    'vouchers_per_browser' => 10,
];
