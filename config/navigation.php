<?php

/*
| Workspace navigation (SRS §11 "dynamic navigation by permission and feature").
| An item is shown only when its route exists and the current user passes its `ability`
| gate and, when it names a `feature` (SRS §11.3 code), the restaurant's plan includes it. Modules that are not built yet are not listed,
| so nothing unavailable is advertised. Labels are translation keys. `active` is an
| optional route-name pattern used to highlight the item.
*/

return [
    'platform' => [
        ['label' => 'Dashboard', 'route' => 'platform.dashboard', 'icon' => 'ti-layout-dashboard', 'ability' => 'platform.access'],
        ['label' => 'Restaurants', 'route' => 'platform.tenants.index', 'icon' => 'ti-building-store', 'ability' => 'platform.tenants.view', 'active' => 'platform.tenants.*'],
        ['label' => 'Plans', 'route' => 'platform.plans.index', 'icon' => 'ti-packages', 'ability' => 'platform.plans.view', 'active' => 'platform.plans.*'],
        ['label' => 'Subscriptions', 'route' => 'platform.subscriptions.index', 'icon' => 'ti-receipt', 'ability' => 'platform.billing.view', 'active' => ['platform.subscriptions.*', 'platform.invoices.*', 'platform.payments.*']],
        ['label' => 'Users', 'route' => 'platform.users.index', 'icon' => 'ti-users', 'ability' => 'platform.users.view', 'active' => 'platform.users.*'],
        ['label' => 'Analytics', 'route' => 'platform.analytics', 'icon' => 'ti-chart-bar', 'ability' => 'platform.analytics.view'],
        ['label' => 'Announcements', 'route' => 'platform.announcements.index', 'icon' => 'ti-speakerphone', 'ability' => 'platform.announcements.manage', 'active' => 'platform.announcements.*'],
        ['label' => 'Support', 'route' => 'platform.support.index', 'icon' => 'ti-lifebuoy', 'ability' => 'platform.support.view', 'active' => 'platform.support.*'],
        ['label' => 'Audit log', 'route' => 'platform.audit-logs.index', 'icon' => 'ti-history', 'ability' => 'platform.audit.view'],
        ['label' => 'Health', 'route' => 'platform.health', 'icon' => 'ti-heartbeat', 'ability' => 'platform.health.view'],
        ['label' => 'Settings', 'route' => 'platform.settings.index', 'icon' => 'ti-settings', 'ability' => 'platform.settings.manage', 'active' => 'platform.settings.*'],
    ],
    'account' => [
        ['label' => 'Dashboard', 'route' => 'account.dashboard', 'icon' => 'ti-home'],
        ['label' => 'My restaurants', 'route' => 'account.restaurants.index', 'icon' => 'ti-building-store'],
        ['label' => 'Profile', 'route' => 'account.profile', 'icon' => 'ti-user-circle'],
        ['label' => 'Platform administration', 'route' => 'platform.dashboard', 'icon' => 'ti-shield-lock', 'ability' => 'platform.access'],
    ],
    'tenant' => [
        ['label' => 'Dashboard', 'route' => 'tenant.dashboard', 'icon' => 'ti-layout-dashboard', 'ability' => 'dashboard.view'],
        ['label' => 'Employees', 'route' => 'tenant.employees.index', 'icon' => 'ti-users', 'ability' => 'employees.view', 'active' => 'tenant.employees.*'],
        ['label' => 'Roles', 'route' => 'tenant.roles.index', 'icon' => 'ti-shield-check', 'ability' => 'roles.view', 'active' => 'tenant.roles.*'],
        ['label' => 'Restaurant setup', 'route' => 'tenant.setup', 'icon' => 'ti-list-check', 'ability' => 'settings.manage', 'active' => 'tenant.setup'],
        ['label' => 'Menus', 'route' => 'tenant.menus.index', 'icon' => 'ti-tools-kitchen-2', 'ability' => 'menus.view', 'active' => 'tenant.menus.*'],
        ['label' => 'Menu items', 'route' => 'tenant.menu-items.index', 'icon' => 'ti-bowl', 'ability' => 'menus.view', 'active' => ['tenant.menu-items.*', 'tenant.modifier-groups.*']],
        ['label' => 'Availability', 'route' => 'tenant.menu-availability', 'icon' => 'ti-toggle-right', 'ability' => 'menus.update', 'active' => 'tenant.menu-availability'],
        ['label' => 'Campaigns', 'route' => 'tenant.campaigns.index', 'icon' => 'ti-speakerphone', 'ability' => 'campaigns.view', 'feature' => 'campaigns.enabled', 'active' => 'tenant.campaigns.*'],
        ['label' => 'Vouchers', 'route' => 'tenant.coupons.index', 'icon' => 'ti-ticket', 'ability' => 'coupons.view', 'active' => 'tenant.coupons.*'],
        ['label' => 'Loyalty', 'route' => 'tenant.loyalty.index', 'icon' => 'ti-award', 'ability' => 'loyalty.view', 'feature' => ['loyalty.points.enabled', 'loyalty.visits.enabled'], 'active' => 'tenant.loyalty.*'],
        ['label' => 'Visits', 'route' => 'tenant.visits.index', 'icon' => 'ti-receipt', 'ability' => 'visits.record', 'active' => 'tenant.visits.*'],
        ['label' => 'Customers', 'route' => 'tenant.customers.index', 'icon' => 'ti-users-group', 'ability' => 'customers.view', 'active' => 'tenant.customers.*'],
        ['label' => 'Reports', 'route' => 'tenant.reports.index', 'icon' => 'ti-chart-bar', 'ability' => 'reports.view', 'active' => 'tenant.reports.*'],
        ['label' => 'Feedback', 'route' => 'tenant.feedback.index', 'icon' => 'ti-message-star', 'ability' => 'feedback.view', 'active' => 'tenant.feedback.*'],
        ['label' => 'QR codes', 'route' => 'tenant.qr-codes.index', 'icon' => 'ti-qrcode', 'ability' => 'qr_codes.view', 'active' => 'tenant.qr-codes.*'],
        ['label' => 'Branches', 'route' => 'tenant.branches.index', 'icon' => 'ti-map-pin', 'ability' => 'branches.view', 'active' => 'tenant.branches.*'],
        ['label' => 'Branding', 'route' => 'tenant.branding.edit', 'icon' => 'ti-palette', 'ability' => 'branding.manage', 'active' => 'tenant.branding.*'],
        ['label' => 'Settings', 'route' => 'tenant.settings.edit', 'icon' => 'ti-settings', 'ability' => 'settings.manage', 'active' => 'tenant.settings.*'],
        ['label' => 'Subscription', 'route' => 'tenant.subscription.show', 'icon' => 'ti-receipt', 'ability' => 'subscription.view', 'active' => 'tenant.subscription.*'],
        ['label' => 'Audit log', 'route' => 'tenant.audit-logs.index', 'icon' => 'ti-history', 'ability' => 'audit_logs.view', 'active' => 'tenant.audit-logs.*'],
        ['label' => 'Support', 'route' => 'tenant.support.index', 'icon' => 'ti-lifebuoy', 'ability' => 'dashboard.view', 'active' => 'tenant.support.*'],
    ],
];
