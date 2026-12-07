<?php

namespace Tests\Feature\Restaurant;

use App\DTOs\Restaurant\ReadinessItem;
use App\Enums\Tenancy\TenantStatus;
use App\Livewire\Tenant\Menu\MenuItemForm;
use App\Models\Menu\Menu;
use App\Models\Restaurant\RestaurantProfile;
use App\Models\Restaurant\RestaurantTable;
use App\Models\Tenancy\Branch;
use App\Services\Restaurant\BranchHoursService;
use App\Services\Restaurant\PublishReadinessService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * SRS §03 onboarding end to end: the owner completes the restaurant configuration over
 * HTTP, the initial branch and draft menu from registration are reused, readiness tracks
 * progress, permissions and plan quotas hold.
 */
class RestaurantSetupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function png(int $w, int $h): UploadedFile
    {
        $gd = imagecreatetruecolor($w, $h);
        imagefill($gd, 0, 0, imagecolorallocate($gd, 30, 120, 80));
        ob_start();
        imagepng($gd);
        $bytes = (string) ob_get_clean();
        imagedestroy($gd);
        $path = tempnam(sys_get_temp_dir(), 'upl');
        file_put_contents($path, $bytes);

        return new UploadedFile($path, 'image.png', 'image/png', null, true);
    }

    /** @return array<string, ReadinessItem> */
    private function readiness($tenant): array
    {
        app()->forgetScopedInstances();

        return $this->inTenant($tenant, fn () => collect(app(PublishReadinessService::class)->check()->items)->keyBy('key')->all());
    }

    public function test_owner_completes_the_restaurant_configuration(): void
    {
        $r = $this->registerTenant(['restaurant_name' => 'Kahawa Corner', 'slug' => 'kahawa', 'plan' => 'business']);
        $t = $r->tenant;
        $branch = $r->branch;
        $this->actingAs($r->owner);

        $this->get($this->tenantUrl($t, 'setup'))->assertOk()
            ->assertSee('Phone number or email for customers')
            ->assertSee('Opening hours for an active branch');
        $this->assertFalse(app(PublishReadinessService::class)->check()->ready(), 'blocking items still open');

        $this->put($this->tenantUrl($t, 'settings/profile'), [
            'display_name' => 'Kahawa Corner', 'description' => 'Coffee and mandazi by the harbour.',
            'phone' => '+255 712 345 678', 'email' => 'hello@kahawa.example', 'timezone' => 'Africa/Dar_es_Salaam',
        ])->assertSessionHasNoErrors();
        $this->put($this->tenantUrl($t, 'settings/social'), ['social' => ['instagram' => 'https://instagram.com/kahawa']])->assertSessionHasNoErrors();
        $this->put($this->tenantUrl($t, 'branches/'.$branch->public_id), [
            'name' => $branch->name, 'slug' => $branch->slug, 'address' => 'Ocean Road 12, Dar es Salaam',
            'phone' => '+255 712 000 111', 'latitude' => '-6.8160837', 'longitude' => '39.2803583',
        ])->assertSessionHasNoErrors();
        $this->put($this->tenantUrl($t, 'branches/'.$branch->public_id.'/hours'), [
            'open' => array_fill(1, 7, '1'),
            'days' => array_fill(1, 7, [['opens' => '07:00', 'closes' => '22:00']]),
        ])->assertSessionHasNoErrors();
        $this->post($this->tenantUrl($t, 'branches/'.$branch->public_id.'/tables/range'), ['from' => 1, 'to' => 12, 'prefix' => 'T', 'capacity' => 4])->assertSessionHasNoErrors();
        $this->post($this->tenantUrl($t, 'branding/logo'), ['image' => $this->png(300, 300)])->assertSessionHasNoErrors();
        $this->post($this->tenantUrl($t, 'branding/cover'), ['image' => $this->png(1200, 500)])->assertSessionHasNoErrors();
        $this->assertFalse($this->readiness($t)['menu_items']->done, 'menu has items (Phase 06)');
        app(TenantContext::class)->set($r->tenant, $r->membership);
        Livewire::actingAs($r->owner)->test(MenuItemForm::class)->set('name', 'Chai')->set('base_price', '1500')->call('save')->assertHasNoErrors();

        $items = $this->readiness($t);
        $this->assertSame([], array_keys(array_filter($items, fn (ReadinessItem $i) => ! $i->done)), 'everything done');
        $readiness = $this->inTenant($t, fn () => app(PublishReadinessService::class)->check());
        $this->assertTrue($readiness->ready());
        $this->assertSame(100, $readiness->percent());

        $this->get($this->tenantUrl($t, 'setup'))->assertOk()->assertSee('100%');
        $this->get($this->tenantUrl($t, 'dashboard'))->assertOk();

        // The registration's branch and draft menu were reused, not duplicated.
        $this->assertSame(1, Branch::acrossTenants()->where('tenant_id', $t->id)->count());
        $this->assertSame(1, Menu::acrossTenants()->where('tenant_id', $t->id)->count());
        $this->assertSame('draft', Menu::acrossTenants()->where('tenant_id', $t->id)->sole()->status->value);
        $this->assertSame(12, RestaurantTable::acrossTenants()->where('branch_id', $branch->id)->count());
        $this->assertSame('-6.8160837', (string) $branch->refresh()->latitude);
    }

    public function test_blocking_and_recommended_items(): void
    {
        $r = $this->registerTenant(['slug' => 'ready-test'], status: TenantStatus::Pending);
        $items = $this->readiness($r->tenant);

        $this->assertFalse($items['approved']->done);
        $this->assertTrue($items['approved']->blocking);
        $this->assertTrue($items['subscription']->done);
        $this->assertTrue($items['profile']->done, 'display name comes from registration');
        $this->assertFalse($items['contact']->done);
        $this->assertFalse($items['hours']->done);
        foreach (['logo', 'cover', 'description', 'tables'] as $recommended) {
            $this->assertFalse($items[$recommended]->blocking, $recommended);
        }

        // Hours on an inactive branch do not count.
        $this->inTenant($r->tenant, function () use ($r): void {
            app(BranchHoursService::class)->replaceWeek($r->branch, [1 => [['opens' => '08:00', 'closes' => '16:00']]], $r->owner);
            $r->branch->forceFill(['status' => 'inactive'])->save();
        });
        $this->assertFalse($this->readiness($r->tenant)['hours']->done);

        // Later phases add checks (Phase 06: menu has items).
        app()->forgetScopedInstances();
        $extended = $this->inTenant($r->tenant, function () {
            $service = app(PublishReadinessService::class);
            $service->extend(fn () => new ReadinessItem('menu_items', 'Menu has items', false, true));

            return $service->check();
        });
        $this->assertContains('menu_items', array_map(fn (ReadinessItem $i) => $i->key, $extended->missing()));
    }

    public function test_settings_and_setup_are_for_settings_managers_only(): void
    {
        $r = $this->registerTenant(['slug' => 'setup-perm']);
        $waiter = $this->addMember($r->tenant, 'waiter');
        $branchManager = $this->addMember($r->tenant, 'branch_manager');

        $this->actingAs($r->owner)->get($this->tenantUrl($r->tenant, 'dashboard'))->assertOk()
            ->assertSee('Restaurant setup')->assertSee('Branding');
        $this->actingAs($waiter->user)->get($this->tenantUrl($r->tenant, 'dashboard'))->assertOk()
            ->assertDontSee($this->tenantUrl($r->tenant, 'settings'))->assertDontSee($this->tenantUrl($r->tenant, 'branding'));

        foreach ([$waiter, $branchManager] as $m) {
            $this->actingAs($m->user)->get($this->tenantUrl($r->tenant, 'settings'))->assertForbidden();
            $this->actingAs($m->user)->post($this->tenantUrl($r->tenant, 'branding/logo'), ['image' => $this->png(300, 300)])->assertForbidden();
        }
        $this->assertNull($this->inTenant($r->tenant, fn () => RestaurantProfile::query()->value('logo_media_id')));
    }

    public function test_plan_quota_still_limits_branches(): void
    {
        $r = $this->registerTenant(['slug' => 'quota-test', 'plan' => 'starter']);

        $this->actingAs($r->owner)->post($this->tenantUrl($r->tenant, 'branches'), ['name' => 'Second Branch', 'slug' => 'second'])
            ->assertRedirect()->assertSessionHas('error');
        $this->assertSame(1, Branch::acrossTenants()->where('tenant_id', $r->tenant->id)->count());

        // Tables are not limited by the plan.
        $this->post($this->tenantUrl($r->tenant, 'branches/'.$r->branch->public_id.'/tables/range'), ['from' => 1, 'to' => 100])->assertSessionHasNoErrors();
        $this->assertSame(100, RestaurantTable::acrossTenants()->where('tenant_id', $r->tenant->id)->count());
    }
}
