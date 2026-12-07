<?php

/*
| Plan features (SRS §11.3). Codes are exactly the SRS feature codes. `type` limit =
| countable quota (usage_limit NULL = unlimited), boolean = on/off.
|
| `proposed_plans` are the SRS §11.3 proposals ("unvalidated"): BillingCatalogSeeder
| inserts them only when a plan or plan feature does not exist yet, so values edited by
| the platform owner are never overwritten. null limit = unlimited.
*/

return [
    'catalog' => [
        'branches.limit' => ['type' => 'limit', 'name' => 'Branches'],
        'employees.limit' => ['type' => 'limit', 'name' => 'Employees'],
        'menu_items.limit' => ['type' => 'limit', 'name' => 'Menu items'],
        'qr_codes.limit' => ['type' => 'limit', 'name' => 'QR codes'],
        'campaigns.limit' => ['type' => 'limit', 'name' => 'Active campaigns'],
        'campaigns.enabled' => ['type' => 'boolean', 'name' => 'Campaigns'],
        'coupons.enabled' => ['type' => 'boolean', 'name' => 'Coupons'],
        'loyalty.points.enabled' => ['type' => 'boolean', 'name' => 'Loyalty points'],
        'loyalty.visits.enabled' => ['type' => 'boolean', 'name' => 'Loyalty visits'],
        'analytics.advanced' => ['type' => 'boolean', 'name' => 'Advanced analytics'],
        'reports.export' => ['type' => 'boolean', 'name' => 'Report exports'],
        'branding.advanced' => ['type' => 'boolean', 'name' => 'Advanced branding'],
        'custom_domain.enabled' => ['type' => 'boolean', 'name' => 'Custom domain'],
    ],

    'proposed_plans' => [
        'starter' => [
            'name' => 'Starter', 'sort_order' => 1, 'monthly_price' => '20000.00',
            'description' => 'One branch with digital menus, QR codes and coupons.',
            'features' => [
                'branches.limit' => 1, 'employees.limit' => 3, 'menu_items.limit' => 100, 'qr_codes.limit' => 20,
                'campaigns.limit' => 2, 'campaigns.enabled' => true, 'coupons.enabled' => true,
                'loyalty.points.enabled' => false, 'loyalty.visits.enabled' => false, 'analytics.advanced' => false,
                'reports.export' => false, 'branding.advanced' => false, 'custom_domain.enabled' => false,
            ],
        ],
        'business' => [
            'name' => 'Business', 'sort_order' => 2, 'monthly_price' => '50000.00',
            'description' => 'Up to three branches, loyalty, advanced analytics and exports.',
            'features' => [
                'branches.limit' => 3, 'employees.limit' => 15, 'menu_items.limit' => 500, 'qr_codes.limit' => 100,
                'campaigns.limit' => 10, 'campaigns.enabled' => true, 'coupons.enabled' => true,
                'loyalty.points.enabled' => true, 'loyalty.visits.enabled' => true, 'analytics.advanced' => true,
                'reports.export' => true, 'branding.advanced' => true, 'custom_domain.enabled' => false,
            ],
        ],
        'premium' => [
            'name' => 'Premium', 'sort_order' => 3, 'monthly_price' => '100000.00',
            'description' => 'Up to ten branches with unlimited menus, QR codes and campaigns.',
            'features' => [
                'branches.limit' => 10, 'employees.limit' => 50, 'menu_items.limit' => null, 'qr_codes.limit' => null,
                'campaigns.limit' => null, 'campaigns.enabled' => true, 'coupons.enabled' => true,
                'loyalty.points.enabled' => true, 'loyalty.visits.enabled' => true, 'analytics.advanced' => true,
                'reports.export' => true, 'branding.advanced' => true, 'custom_domain.enabled' => false,
            ],
        ],
    ],
];
