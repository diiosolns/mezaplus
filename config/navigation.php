<?php

/*
| Workspace navigation (SRS §11 "dynamic navigation by permission and feature").
| An item is shown only when its route exists and the current user passes its `ability`
| gate (and, from Phase 04, its `feature`). Modules that are not built yet are not listed,
| so nothing unavailable is advertised. Labels are translation keys. `active` is an
| optional route-name pattern used to highlight the item.
*/

return [
    'platform' => [
        ['label' => 'Dashboard', 'route' => 'platform.dashboard', 'icon' => 'ti-layout-dashboard', 'ability' => 'platform.access'],
        ['label' => 'Restaurants', 'route' => 'platform.tenants.index', 'icon' => 'ti-building-store', 'ability' => 'platform.tenants.view', 'active' => 'platform.tenants.*'],
        ['label' => 'Settings', 'route' => 'platform.settings.index', 'icon' => 'ti-settings', 'ability' => 'platform.settings.manage'],
    ],
    'account' => [
        ['label' => 'Dashboard', 'route' => 'account.dashboard', 'icon' => 'ti-home'],
        ['label' => 'My restaurants', 'route' => 'account.restaurants.index', 'icon' => 'ti-building-store'],
        ['label' => 'Profile', 'route' => 'account.profile', 'icon' => 'ti-user-circle'],
        ['label' => 'Platform administration', 'route' => 'platform.dashboard', 'icon' => 'ti-shield-lock', 'ability' => 'platform.access'],
    ],
    'tenant' => [
        ['label' => 'Dashboard', 'route' => 'tenant.dashboard', 'icon' => 'ti-layout-dashboard', 'ability' => 'dashboard.view'],
    ],
];
