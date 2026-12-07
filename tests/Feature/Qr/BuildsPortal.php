<?php

namespace Tests\Feature\Qr;

use App\DTOs\Tenancy\TenantRegistrationResult;
use App\Models\Billing\Feature;
use App\Models\Billing\PlanFeature;
use App\Models\Billing\TenantSubscription;
use App\Models\Menu\Menu;
use App\Models\Qr\QrCode;
use App\Models\Restaurant\RestaurantTable;
use App\Services\Menu\MenuService;
use App\Services\Qr\QRCodeService;
use App\Services\Restaurant\TableService;
use Tests\Feature\Menu\BuildsMenus;

/** Shared set-up for the Phase 07 QR and portal tests. */
trait BuildsPortal
{
    use BuildsMenus;

    /**
     * A restaurant with a published main menu ("Mains" with Pilau 8,000 and Chai 1,500)
     * and table T1 in its primary branch.
     *
     * @return array{r: TenantRegistrationResult, menu: Menu, table: RestaurantTable}
     */
    protected function livePortal(string $slug, string $name = 'Mama Portal'): array
    {
        $r = $this->readyRestaurant(['slug' => $slug, 'restaurant_name' => $name]);
        $menu = $this->mainMenu($r);
        $mains = $this->category($r, $menu, 'Mains', ['translations' => ['sw' => ['name' => 'Vyakula vikuu']]]);
        $this->place($r, $this->item($r, 'Pilau', '8000', ['translations' => ['sw' => ['name' => 'Pilau ya nyama']]]), $mains);
        $this->place($r, $this->item($r, 'Chai', '1500'), $mains);
        $this->inTenant($r->tenant, fn () => app(MenuService::class)->publish($menu, $r->owner));
        $table = $this->inTenant($r->tenant, fn () => app(TableService::class)->create($r->branch, ['table_number' => 'T1'], $r->owner));
        app()->forgetScopedInstances();

        return ['r' => $r, 'menu' => $this->inTenant($r->tenant, fn () => $menu->fresh()), 'table' => $table];
    }

    /** @param  array<string, mixed>  $data */
    protected function qr(TenantRegistrationResult $r, array $data): QrCode
    {
        $code = $this->inTenant($r->tenant, fn () => app(QRCodeService::class)->generate($data, $r->owner));
        app()->forgetScopedInstances();

        return $code;
    }

    protected function tableCode(array $live): QrCode
    {
        return $this->qr($live['r'], ['type' => 'table', 'branch' => $live['r']->branch->public_id, 'table' => $live['table']->public_id]);
    }

    protected function setQrLimit(TenantRegistrationResult $r, ?int $limit): void
    {
        $planId = TenantSubscription::acrossTenants()->where('tenant_id', $r->tenant->id)->value('plan_id');
        $featureId = Feature::query()->where('code', QRCodeService::LIMIT)->value('id');
        PlanFeature::query()->where('plan_id', $planId)->where('feature_id', $featureId)->update(['usage_limit' => $limit]);
        app()->forgetScopedInstances();
    }

    protected function phone(): array
    {
        return ['User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148'];
    }
}
