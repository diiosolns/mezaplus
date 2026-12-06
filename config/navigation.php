<?php

/*
| Workspace navigation (SRS §11 "dynamic navigation by permission and feature").
| An item is shown only when its route exists and the current user passes its `ability`
| gate (and, from Phase 04, its `feature`). Modules that are not built yet are not listed,
| so nothing unavailable is advertised. Labels are translation keys.
*/

return [
    'platform' => [
        ['label' => 'Dashboard', 'route' => 'platform.dashboard', 'icon' => 'ti-layout-dashboard', 'ability' => 'platform.access'],
        ['label' => 'Settings', 'route' => 'platform.settings.index', 'icon' => 'ti-settings', 'ability' => 'platform.settings.manage'],
    ],
    'account' => [
        ['label' => 'Dashboard', 'route' => 'account.dashboard', 'icon' => 'ti-home'],
        ['label' => 'Profile', 'route' => 'account.profile', 'icon' => 'ti-user-circle'],
        ['label' => 'Platform administration', 'route' => 'platform.dashboard', 'icon' => 'ti-shield-lock', 'ability' => 'platform.access'],
    ],
];
