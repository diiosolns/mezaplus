<?php

namespace Tests\Feature\Menu;

use App\DTOs\Tenancy\TenantRegistrationResult;
use App\Models\Billing\Feature;
use App\Models\Billing\PlanFeature;
use App\Models\Billing\TenantSubscription;
use App\Models\Menu\Menu;
use App\Models\Menu\MenuCategory;
use App\Models\Menu\MenuItem;
use App\Models\Restaurant\RestaurantProfile;
use App\Services\Menu\MenuCategoryService;
use App\Services\Menu\MenuItemService;
use App\Services\Restaurant\BranchHoursService;
use Illuminate\Http\UploadedFile;

/** Shared set-up for the Phase 06 menu tests. */
trait BuildsMenus
{
    /** A restaurant that passes every blocking readiness item except "menu has items". */
    protected function readyRestaurant(array $input = []): TenantRegistrationResult
    {
        $r = $this->registerTenant($input);
        $this->inTenant($r->tenant, function () use ($r): void {
            RestaurantProfile::query()->firstOrFail()->forceFill(['phone' => '+255712345678'])->save();
            app(BranchHoursService::class)->replaceWeek($r->branch, [1 => [['opens' => '08:00', 'closes' => '22:00']]], $r->owner);
        });
        app()->forgetScopedInstances();

        return $r;
    }

    protected function mainMenu(TenantRegistrationResult $r): Menu
    {
        return $this->inTenant($r->tenant, fn () => Menu::query()->orderBy('id')->firstOrFail());
    }

    protected function category(TenantRegistrationResult $r, Menu $menu, string $name, array $extra = []): MenuCategory
    {
        return $this->inTenant($r->tenant, fn () => app(MenuCategoryService::class)->create($menu, ['name' => $name] + $extra, $r->owner));
    }

    protected function item(TenantRegistrationResult $r, string $name, string $price = '5000', array $extra = []): MenuItem
    {
        return $this->inTenant($r->tenant, fn () => app(MenuItemService::class)->create(['name' => $name, 'base_price' => $price] + $extra, $r->owner));
    }

    protected function place(TenantRegistrationResult $r, MenuItem $item, MenuCategory $category): void
    {
        $this->inTenant($r->tenant, fn () => app(MenuItemService::class)->place($item, $category, $r->owner));
    }

    /** Sets the item limit of the restaurant's current plan. */
    protected function setItemLimit(TenantRegistrationResult $r, ?int $limit): void
    {
        $planId = TenantSubscription::acrossTenants()->where('tenant_id', $r->tenant->id)->value('plan_id');
        $featureId = Feature::query()->where('code', MenuItemService::LIMIT)->value('id');
        PlanFeature::query()->where('plan_id', $planId)->where('feature_id', $featureId)->update(['usage_limit' => $limit]);
        app()->forgetScopedInstances();
    }

    protected function photo(int $w = 800, int $h = 600): UploadedFile
    {
        $gd = imagecreatetruecolor($w, $h);
        imagefill($gd, 0, 0, imagecolorallocate($gd, 200, 90, 40));
        ob_start();
        imagepng($gd);
        $bytes = (string) ob_get_clean();
        imagedestroy($gd);
        $path = tempnam(sys_get_temp_dir(), 'menu');
        file_put_contents($path, $bytes);

        return new UploadedFile($path, 'dish.png', 'image/png', null, true);
    }
}
