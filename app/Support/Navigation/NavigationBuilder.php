<?php

namespace App\Support\Navigation;

use App\Services\Billing\FeatureAccessService;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

final class NavigationBuilder
{
    /**
     * Items for an area (config/navigation.php). An item is listed only when its route
     * exists, the user passes its ability and, for a
     * `feature` item, the restaurant's plan includes the feature. `tenant.*` routes are built for the tenant
     * in context and are skipped when there is none.
     *
     * @return list<array{label: string, url: string, icon: string, active: bool}>
     */
    public static function for(string $area): array
    {
        $items = [];
        $tenant = app(TenantContext::class)->tenant();

        foreach ((array) config("navigation.{$area}", []) as $item) {
            if (! Route::has($item['route'])) {
                continue;
            }

            $isTenantRoute = str_starts_with($item['route'], 'tenant.');

            if ($isTenantRoute && $tenant === null) {
                continue;
            }

            if (isset($item['ability']) && ! Gate::allows($item['ability'])) {
                continue;
            }

            // A list of features means any of them (loyalty points or visit stamps).
            if (isset($item['feature']) && ($tenant === null || array_filter((array) $item['feature'],
                fn (string $feature): bool => app(FeatureAccessService::class)->enabled($tenant, $feature)) === [])) {
                continue;
            }

            $items[] = [
                'label' => __($item['label']),
                'url' => $isTenantRoute ? route($item['route'], ['tenant' => $tenant]) : route($item['route']),
                'icon' => $item['icon'] ?? 'ti-point',
                'active' => request()->routeIs(...(array) ($item['active'] ?? $item['route'])),
            ];
        }

        return $items;
    }
}
