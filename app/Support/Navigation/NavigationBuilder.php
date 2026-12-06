<?php

namespace App\Support\Navigation;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

final class NavigationBuilder
{
    /**
     * @return list<array{label: string, url: string, icon: string, active: bool}>
     */
    public static function for(string $area): array
    {
        $items = [];

        foreach ((array) config("navigation.{$area}", []) as $item) {
            if (! Route::has($item['route'])) {
                continue;
            }

            if (isset($item['ability']) && ! Gate::allows($item['ability'])) {
                continue;
            }

            $items[] = [
                'label' => __($item['label']),
                'url' => route($item['route']),
                'icon' => $item['icon'] ?? 'ti-point',
                'active' => request()->routeIs($item['route']),
            ];
        }

        return $items;
    }
}
