<?php

namespace Tests\Feature\Qr;

use App\Enums\Menu\MenuItemStatus;
use App\Events\Qr\QRCodeScanned;
use App\Models\Billing\TenantSubscription;
use App\Models\Menu\MenuItem;
use App\Models\Qr\EngagementEvent;
use App\Models\Qr\QrScanEvent;
use App\Models\Qr\VisitorSession;
use App\Services\Menu\MenuBranchOverrideService;
use App\Services\Menu\MenuItemService;
use App\Services\Menu\MenuService;
use App\Services\Qr\QRCodeService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Phase 07 public scan and portal pages (SRS §04, §09.3, §11; ADR-0017). */
class PublicPortalTest extends TestCase
{
    use BuildsPortal, RefreshDatabase;

    private function scan(string $token, array $headers = []): TestResponse
    {
        return $this->withHeaders($headers + $this->phone())->get('/q/'.$token);
    }

    private function itemId(array $live, string $name): string
    {
        return $this->inTenant($live['r']->tenant, fn () => MenuItem::query()->where('name', $name)->value('public_id'));
    }

    private function rows(array $live, string $model, array $where = []): int
    {
        return $model::acrossTenants()->where('tenant_id', $live['r']->tenant->id)->where($where)->count();
    }

    public function test_a_table_scan_resolves_branch_and_table_and_records_scan_and_visit(): void
    {
        $live = $this->livePortal('scan-table');
        $code = $this->tableCode($live);
        $menuUrl = route('customer.menu', ['restaurant' => 'scan-table', 'menu' => $live['menu']->public_id, 'branch' => $live['r']->branch->slug]);

        $response = $this->scan($code->public_token)->assertRedirect($menuUrl)
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertCookie(config('qr.visitor_cookie'), null, false);
        $cookie = collect($response->headers->getCookies())->firstWhere(fn ($c) => $c->getName() === config('qr.visitor_cookie'));
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', strtolower((string) $cookie->getSameSite()));
        $this->assertNull(collect($response->headers->getCookies())->first(fn ($c) => in_array($c->getName(), ['XSRF-TOKEN', config('session.cookie')], true)), 'no session or CSRF cookie');

        $scan = QrScanEvent::acrossTenants()->where('tenant_id', $live['r']->tenant->id)->sole();
        $this->assertSame([$code->id, $live['r']->branch->id, $live['table']->id, 'mobile'], [$scan->qr_code_id, $scan->branch_id, $scan->table_id, $scan->device_type->value]);
        $this->assertNotNull($scan->visitor_id);
        $this->assertSame(1, $this->rows($live, EngagementEvent::class, ['event_type' => 'visit']));
        $this->assertSame(1, $this->rows($live, EngagementEvent::class, ['event_type' => 'qr_scan']));

        // Same browser again: another scan, the same visitor, still one visit.
        $this->withUnencryptedCookie(config('qr.visitor_cookie'), $cookie->getValue());
        $this->scan($code->public_token)->assertRedirect($menuUrl);
        $this->get($menuUrl)->assertOk()->assertSee('Pilau');
        $this->assertSame(2, $this->rows($live, QrScanEvent::class));
        $this->assertSame(1, $this->rows($live, VisitorSession::class));
        $this->assertSame(1, $this->rows($live, EngagementEvent::class, ['event_type' => 'visit']));
        $this->assertSame(1, $this->rows($live, EngagementEvent::class, ['event_type' => 'menu_view']));

        // After 30 idle minutes the next scan is a new visit.
        $this->travel(31)->minutes();
        $this->scan($code->public_token);
        $this->assertSame(2, $this->rows($live, EngagementEvent::class, ['event_type' => 'visit']));

        // Nothing identifying is stored.
        $session = VisitorSession::acrossTenants()->sole();
        $this->assertNotSame($cookie->getValue(), $session->public_id);
        $this->assertSame(64, strlen($session->public_id));
        foreach (['qr_scan_events', 'visitor_sessions', 'engagement_events'] as $table) {
            $columns = Schema::getColumnListing($table);
            $this->assertEmpty(array_intersect($columns, ['ip', 'ip_address', 'user_agent', 'search', 'query']), $table);
        }
    }

    public function test_branch_and_restaurant_codes_and_menu_choice(): void
    {
        $live = $this->livePortal('scan-types');
        $r = $live['r'];
        $harbour = $this->addBranch($r->tenant, 'Harbour');
        $branchCode = $this->qr($r, ['type' => 'branch', 'branch' => $harbour->public_id]);
        $restaurantCode = $this->qr($r, ['type' => 'restaurant']);

        $this->scan($branchCode->public_token)->assertRedirect(route('customer.menu', ['restaurant' => 'scan-types', 'menu' => $live['menu']->public_id, 'branch' => $harbour->slug]));
        // Two active branches and no choice in the code: the menu without a branch.
        $this->scan($restaurantCode->public_token)->assertRedirect(route('customer.menu', ['restaurant' => 'scan-types', 'menu' => $live['menu']->public_id]));

        // A second published menu: the scan lists both.
        $drinks = $this->inTenant($r->tenant, fn () => app(MenuService::class)->create(['name' => 'Drinks'], $r->owner));
        $this->place($r, $this->item($r, 'Juice', '3000'), $this->category($r, $drinks, 'Cold'));
        $this->inTenant($r->tenant, fn () => app(MenuService::class)->publish($drinks, $r->owner));
        app()->forgetScopedInstances();
        $this->scan($branchCode->public_token)->assertRedirect(route('customer.menus', ['restaurant' => 'scan-types', 'branch' => $harbour->slug]));
        $this->get(route('customer.menus', ['restaurant' => 'scan-types', 'branch' => $harbour->slug]))->assertOk()->assertSee('Drinks')->assertSee('Main Menu');

        // The menu offered only at Harbour is not shown for the main branch.
        $this->inTenant($r->tenant, fn () => app(MenuService::class)->setBranches($drinks, [$harbour->public_id], $r->owner));
        app()->forgetScopedInstances();
        $this->get(route('customer.menu', ['restaurant' => 'scan-types', 'menu' => $drinks->public_id, 'branch' => $r->branch->slug]))->assertNotFound();
        $this->get(route('customer.menu', ['restaurant' => 'scan-types', 'menu' => $drinks->public_id, 'branch' => $harbour->slug]))->assertOk()->assertSee('Juice');
    }

    public function test_unknown_malformed_inactive_and_suspended_codes_look_the_same(): void
    {
        $live = $this->livePortal('scan-404');
        $code = $this->tableCode($live);
        $inactive = $this->qr($live['r'], ['type' => 'restaurant']);
        $this->inTenant($live['r']->tenant, fn () => app(QRCodeService::class)->deactivate($inactive, $live['r']->owner));

        $bodies = [];
        foreach ([QRCodeService::token(), 'short', $inactive->public_token] as $token) {
            $bodies[] = $this->scan($token)->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
                ->assertSee(__('This code or page is not active. Please ask staff for the menu.'))->assertDontSee('Mama Portal')->getContent();
        }
        $this->scan(str_repeat('a', 19).'%27')->assertNotFound();
        $live['r']->tenant->forceFill(['status' => 'suspended'])->save();
        $bodies[] = $this->scan($code->public_token)->assertNotFound()->getContent();
        $this->assertCount(1, array_unique($bodies), 'no way to tell which tokens exist');
        $this->assertSame(0, $this->rows($live, QrScanEvent::class), 'refused scans are not counted');
        $this->get('/r/scan-404')->assertNotFound();
    }

    public function test_a_restricted_subscription_is_temporarily_unavailable(): void
    {
        config(['billing.restricted.public_menu_when_restricted' => false]);
        $live = $this->livePortal('scan-503');
        $code = $this->tableCode($live);
        TenantSubscription::acrossTenants()->where('tenant_id', $live['r']->tenant->id)->update(['ends_at' => now()->subDays(30), 'grace_ends_at' => now()->subDay(), 'trial_ends_at' => now()->subDays(30), 'restricted_at' => now()]);
        app()->forgetScopedInstances();

        $this->scan($code->public_token)->assertStatus(503)->assertSee(__('Menu temporarily unavailable'));
        $this->get('/r/scan-503/menu/'.$live['menu']->public_id)->assertStatus(503)->assertDontSee('Pilau');
    }

    public function test_the_token_survives_menu_changes_and_drafts_stay_hidden(): void
    {
        $live = $this->livePortal('scan-survive');
        $r = $live['r'];
        $code = $this->tableCode($live);
        $service = fn (): MenuService => app(MenuService::class);

        $this->inTenant($r->tenant, fn () => $service()->update($live['menu'], ['name' => 'Lunch'], $r->owner));
        $this->item($r, 'Draft dish', '1000');
        app()->forgetScopedInstances();
        $target = $this->scan($code->public_token)->assertRedirect()->headers->get('Location');
        $this->get($target)->assertOk()->assertSee('Lunch')->assertDontSee('Draft dish');

        // Unpublished: same token, a friendly "no menu right now" list instead of the draft.
        $this->inTenant($r->tenant, fn () => $service()->unpublish($live['menu'], $r->owner));
        app()->forgetScopedInstances();
        $target = $this->scan($code->public_token)->assertRedirect(route('customer.menus', ['restaurant' => 'scan-survive', 'branch' => $r->branch->slug]))->headers->get('Location');
        $this->get($target)->assertOk()->assertDontSee('Pilau');
        $this->get('/r/scan-survive/menu/'.$live['menu']->public_id)->assertNotFound();
        $this->get('/r/scan-survive/items/'.$this->itemId($live, 'Pilau'))->assertNotFound();

        $this->inTenant($r->tenant, fn () => $service()->publish($live['menu'], $r->owner));
        app()->forgetScopedInstances();
        $this->get($this->scan($code->public_token)->headers->get('Location'))->assertOk()->assertSee('Pilau');
    }

    public function test_items_pages_show_only_visible_items_with_branch_prices_and_language(): void
    {
        $live = $this->livePortal('portal-items');
        $r = $live['r'];
        $pilau = $this->itemId($live, 'Pilau');
        $base = '/r/portal-items';

        $this->get("$base/items/$pilau")->assertOk()->assertSee('Pilau')->assertSee('8,000');
        $this->get("$base/items/$pilau?lang=sw")->assertOk()->assertSee('Pilau ya nyama')->assertSee('lang="sw"', false)
            ->assertCookie(config('qr.locale_cookie'), 'sw', false);
        $this->withUnencryptedCookie(config('qr.locale_cookie'), 'sw')->get("$base/menu/".$live['menu']->public_id)->assertOk()->assertSee('Vyakula vikuu');
        $this->withUnencryptedCookie(config('qr.locale_cookie'), 'xx')->get("$base/items/$pilau?lang=fr")->assertOk()->assertSee('lang="en"', false);

        // Branch price.
        $model = $this->inTenant($r->tenant, fn () => MenuItem::query()->where('public_id', $pilau)->firstOrFail());
        $this->inTenant($r->tenant, fn () => app(MenuBranchOverrideService::class)->setItem($model, $r->branch, '9500', true, $r->owner));
        app()->forgetScopedInstances();
        $this->get("$base/items/$pilau?branch=".$r->branch->slug)->assertOk()->assertSee('9,500');

        // Hidden, archived and unplaced items, and unknown ids, are not found.
        $this->inTenant($r->tenant, fn () => app(MenuItemService::class)->setStatus($model, MenuItemStatus::Hidden, $r->owner));
        app()->forgetScopedInstances();
        $this->get("$base/items/$pilau")->assertNotFound();
        $this->get("$base/menu/".$live['menu']->public_id)->assertOk()->assertDontSee('Pilau')->assertSee('Chai');
        $unplaced = $this->item($r, 'Library only', '100');
        $this->get("$base/items/".$unplaced->public_id)->assertNotFound();
        $this->get("$base/items/not-an-id")->assertNotFound();
        $this->get("$base/menu/01HZZZZZZZZZZZZZZZZZZZZZZZ")->assertNotFound();
    }

    public function test_menu_schedule_is_respected(): void
    {
        $live = $this->livePortal('portal-schedule');
        $r = $live['r'];
        $this->travelTo(CarbonImmutable::parse('2026-12-07 08:00', $r->tenant->timezone)); // a Monday
        $this->inTenant($r->tenant, fn () => app(MenuService::class)->saveSchedule($live['menu'], [1 => [['starts' => '06:00', 'ends' => '11:00']]], $r->owner));
        app()->forgetScopedInstances();
        $this->get('/r/portal-schedule/menu/'.$live['menu']->public_id)->assertOk()->assertSee('Pilau');

        // After the window closes (the cached page expires at the boundary).
        $this->travelTo(CarbonImmutable::parse('2026-12-07 12:00', $r->tenant->timezone));
        app()->forgetScopedInstances();
        $this->get('/r/portal-schedule/menu/'.$live['menu']->public_id)->assertNotFound();
    }

    public function test_restaurant_page_and_tenant_isolation(): void
    {
        $a = $this->livePortal('iso-a', 'Alpha Grill');
        $b = $this->livePortal('iso-b', 'Beta Cafe');
        $this->inTenant($b['r']->tenant, fn () => MenuItem::query()->where('name', 'Pilau')->update(['name' => 'Beta pilau']));
        app()->forgetScopedInstances();

        $this->get('/r/iso-a')->assertOk()->assertSee('Alpha Grill')->assertDontSee('Beta Cafe')
            ->assertSee('<html lang="en"', false)->assertSee('name="viewport"', false)->assertSee(__('Skip to content'))->assertSee('id="main"', false);
        $this->get('/r/iso-a/menu/'.$a['menu']->public_id)->assertOk()->assertSee('Pilau')->assertDontSee('Beta pilau');
        $this->get('/r/iso-b/menu/'.$b['menu']->public_id)->assertOk()->assertSee('Beta pilau');

        // One restaurant's ids through the other's address.
        $this->get('/r/iso-a/menu/'.$b['menu']->public_id)->assertNotFound();
        $this->get('/r/iso-a/items/'.$this->itemId($b, 'Beta pilau'))->assertNotFound();
        // Cached menu pages are per restaurant (warm A, then read B).
        $this->get('/r/iso-a/menu/'.$a['menu']->public_id)->assertDontSee('Beta pilau');
        $this->get('/r/iso-b/menu/'.$b['menu']->public_id)->assertDontSee('>Pilau<', false);
        $this->get('/r/NOT_A_SLUG')->assertNotFound();
    }

    public function test_dnt_and_bots_and_failing_listeners_do_not_break_browsing(): void
    {
        $live = $this->livePortal('portal-privacy');
        $code = $this->tableCode($live);

        $this->scan($code->public_token, ['DNT' => '1'])->assertRedirect()->assertCookieMissing(config('qr.visitor_cookie'));
        $this->assertSame(1, $this->rows($live, QrScanEvent::class));
        $this->assertNull(QrScanEvent::acrossTenants()->sole()->visitor_id);
        $this->scan($code->public_token, ['Sec-GPC' => '1'])->assertCookieMissing(config('qr.visitor_cookie'));
        $this->assertSame(0, $this->rows($live, VisitorSession::class));

        $this->withHeaders(['User-Agent' => 'Googlebot/2.1 (+http://www.google.com/bot.html)'])->get('/q/'.$code->public_token)->assertRedirect();
        $this->assertSame(2, $this->rows($live, QrScanEvent::class), 'bots are not counted');

        // A broken listener or a broken tracking table does not stop the customer.
        Event::listen(QRCodeScanned::class, fn () => throw new \RuntimeException('listener down'));
        $this->scan($code->public_token)->assertRedirect();
        Schema::rename('engagement_events', 'engagement_events_off');
        try {
            $this->scan($code->public_token)->assertRedirect();
            $this->get('/r/portal-privacy/menu/'.$live['menu']->public_id)->assertOk()->assertSee('Pilau');
        } finally {
            Schema::rename('engagement_events_off', 'engagement_events');
        }
    }

    public function test_public_media_serves_only_public_images_with_thumbnails(): void
    {
        Storage::fake('local');
        $live = $this->livePortal('portal-media');
        $r = $live['r'];
        $model = $this->inTenant($r->tenant, fn () => MenuItem::query()->where('name', 'Pilau')->firstOrFail());
        $image = $this->inTenant($r->tenant, fn () => app(MenuItemService::class)->addImage($model, $this->photo(1600, 1200), $r->owner));
        $media = $this->inTenant($r->tenant, fn () => $image->media()->firstOrFail());
        $other = $this->livePortal('portal-media-b');
        app()->forgetScopedInstances();

        $url = route('customer.media', ['restaurant' => 'portal-media', 'media' => $media->public_id]);
        $response = $this->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('max-age=', (string) $response->headers->get('Cache-Control'));
        $thumb = $this->get(route('customer.media', ['restaurant' => 'portal-media', 'media' => $media->public_id, 'variant' => 'thumb']))->assertOk();
        $this->assertSame(480, getimagesizefromstring($thumb->getContent())[0] ?? null);

        $this->get(route('customer.media', ['restaurant' => 'portal-media-b', 'media' => $media->public_id]))->assertNotFound();
        $this->inTenant($r->tenant, fn () => app(MenuItemService::class)->setStatus($model, MenuItemStatus::Archived, $r->owner));
        app()->forgetScopedInstances();
        $this->get($url)->assertNotFound();
        $this->get(route('customer.media', ['restaurant' => 'portal-media', 'media' => '01HZZZZZZZZZZZZZZZZZZZZZZZ']))->assertNotFound();
        unset($other);
    }

    public function test_scans_and_pages_are_rate_limited(): void
    {
        $live = $this->livePortal('portal-limits');
        $code = $this->tableCode($live);
        for ($i = 0; $i < 60; $i++) {
            $this->scan($code->public_token)->assertRedirect();
        }
        $this->scan($code->public_token)->assertStatus(429);
    }
}
