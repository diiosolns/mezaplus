<?php

/*
| Indicative plans from SRS §11.3. Shown on the pricing page labelled as indicative
| (unvalidated proposals). Since Phase 04 the pricing page reads the live billing catalogue;
| these values are only the fallback before it is seeded (config/features.php seeds it).
| null = unlimited. Amounts are DECIMAL strings in TZS.
*/

return [
    'indicative_plans' => [
        [
            'code' => 'starter',
            'name' => 'Starter',
            'monthly_price' => '20000.00',
            'branches' => 1, 'employees' => 3, 'menu_items' => 100, 'qr_codes' => 20, 'active_campaigns' => 2,
            'coupons' => true, 'loyalty' => false, 'branding_analytics' => 'basic', 'exports' => false,
        ],
        [
            'code' => 'business',
            'name' => 'Business',
            'monthly_price' => '50000.00',
            'branches' => 3, 'employees' => 15, 'menu_items' => 500, 'qr_codes' => 100, 'active_campaigns' => 10,
            'coupons' => true, 'loyalty' => true, 'branding_analytics' => 'advanced', 'exports' => true,
            'highlight' => true,
        ],
        [
            'code' => 'premium',
            'name' => 'Premium',
            'monthly_price' => '100000.00',
            'branches' => 10, 'employees' => 50, 'menu_items' => null, 'qr_codes' => null, 'active_campaigns' => null,
            'coupons' => true, 'loyalty' => true, 'branding_analytics' => 'advanced', 'exports' => true,
        ],
    ],
];
