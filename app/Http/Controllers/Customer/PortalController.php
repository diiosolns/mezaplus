<?php

namespace App\Http\Controllers\Customer;

use App\Enums\Qr\EngagementEventType;
use App\Enums\Tenancy\BranchStatus;
use App\Http\Controllers\Controller;
use App\Models\Menu\Menu;
use App\Models\Menu\MenuCategory;
use App\Models\Menu\MenuItem;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Services\Campaign\CampaignSelectionService;
use App\Services\Menu\MenuAvailabilityService;
use App\Services\Qr\PublicPortal;
use App\Services\Qr\ScanTrackingService;
use App\Services\Restaurant\BranchHoursService;
use App\Services\Restaurant\BrandingService;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public customer pages (SRS §09.3, §11 customer layout, ADR-0017): /r/{restaurant},
 * /r/{restaurant}/menu, /r/{restaurant}/menu/{menu}, /r/{restaurant}/items/{item}.
 *
 * Anonymous, no session, published content only: every menu and item comes from
 * MenuAvailabilityService (published, offered at the branch, inside its schedule, plan
 * allows the public menu). Drafts, archived menus and hidden items are a 404, the same as
 * unknown addresses. Views are recorded through ScanTrackingService, which never throws.
 */
class PortalController extends Controller
{
    protected PublicPortal $portal;

    protected MenuAvailabilityService $availability;

    protected BrandingService $branding;

    protected ScanTrackingService $tracking;

    /**
     * Services are resolved per request, not in the constructor: the router keeps controller
     * instances, and these depend on the request-scoped TenantContext.
     */
    protected function boot(): void
    {
        $this->portal = app(PublicPortal::class);
        $this->availability = app(MenuAvailabilityService::class);
        $this->branding = app(BrandingService::class);
        $this->tracking = app(ScanTrackingService::class);
    }

    public function restaurant(Request $request, string $restaurant, BranchHoursService $hours): Response
    {
        return $this->page($request, $restaurant, function (Tenant $tenant, ?Branch $branch, string $locale) use ($hours): Response {
            $branches = Branch::query()->where('status', BranchStatus::Active->value)->orderByDesc('is_primary')->orderBy('name')->get();

            return $this->view('customer.restaurant', $tenant, $branch, $locale, [
                'branches' => $branches,
                'menus' => $this->available($tenant, $branch, $locale),
                'openNow' => $branch !== null ? $hours->isOpenAt($branch, now()) : null,
                'todayPeriods' => $branch !== null ? $hours->periodsOn($branch, now()->setTimezone($tenant->timezone)->toImmutable()->startOfDay()) : [],
            ]);
        });
    }

    public function menus(Request $request, string $restaurant): Response
    {
        return $this->page($request, $restaurant, function (Tenant $tenant, ?Branch $branch, string $locale): Response {
            $menus = $this->available($tenant, $branch, $locale);
            if (count($menus) === 1) {
                return redirect()->route('customer.menu', ['restaurant' => $tenant->slug, 'menu' => $menus[0]['public_id']] + PublicPortal::query($branch));
            }

            return $this->view('customer.menus', $tenant, $branch, $locale, ['menus' => $menus]);
        });
    }

    public function menu(Request $request, string $restaurant, string $menu): Response
    {
        return $this->page($request, $restaurant, function (Tenant $tenant, ?Branch $branch, string $locale) use ($request, $menu): Response {
            $view = preg_match('/^[0-9A-Z]{26}$/', $menu) === 1 ? $this->availability->publicMenu($tenant, $menu, $branch, $locale, now()) : null;
            if ($view === null) {
                return $this->unavailable(404, $tenant);
            }

            $menuId = Menu::query()->where('public_id', $menu)->value('id');
            $this->tracking->recordView($tenant, $branch, EngagementEventType::MenuView, 'menu', (int) $menuId, $request);

            return $this->view('customer.menu', $tenant, $branch, $locale, [
                'menu' => $view,
                'otherMenus' => array_values(array_filter($this->available($tenant, $branch, $locale), fn (array $m): bool => $m['public_id'] !== $menu)),
            ]);
        });
    }

    public function item(Request $request, string $restaurant, string $item): Response
    {
        return $this->page($request, $restaurant, function (Tenant $tenant, ?Branch $branch, string $locale) use ($request, $item): Response {
            $found = preg_match('/^[0-9A-Z]{26}$/', $item) === 1 ? $this->findItem($tenant, $branch, $locale, $item) : null;
            if ($found === null) {
                return $this->unavailable(404, $tenant);
            }

            $itemId = MenuItem::query()->where('public_id', $item)->value('id');
            $this->tracking->recordView($tenant, $branch, EngagementEventType::ItemView, 'menu_item', (int) $itemId, $request);

            return $this->view('customer.item', $tenant, $branch, $locale, $found);
        });
    }

    /**
     * POST /r/{restaurant}/beacon/category (ADR-0021 §1): a category chip was tapped. Same-site
     * only, rate limited, no body but the category's public id; answers 204 whatever happens
     * (except another site, 403) so it reveals nothing. Bots, DNT and GPC are handled by
     * ScanTrackingService as for every view.
     */
    public function categoryView(Request $request, string $restaurant): Response
    {
        $this->boot();
        if (! $this->sameOrigin($request)) {
            return response()->noContent(403);
        }
        $tenant = $this->portal->tenant($restaurant);
        $category = $request->input('category');
        if ($tenant !== null && $this->portal->visible($tenant) && is_string($category) && preg_match('/^[0-9A-Z]{26}$/', $category) === 1) {
            $id = app(TenantContext::class)->run($tenant, fn () => MenuCategory::query()->where('public_id', $category)->where('status', 'active')->value('id'));
            if ($id !== null) {
                $this->tracking->recordView($tenant, $this->portal->branch($request, $tenant), EngagementEventType::CategoryView, 'menu_category', (int) $id, $request);
            }
        }

        return response()->noContent()->withHeaders(['Cache-Control' => 'no-store']);
    }

    /**
     * Common checks: restaurant active (else 404), menu visible on the plan (else 503),
     * language and branch resolved.
     *
     * @param  Closure(Tenant, ?Branch, string): Response  $render
     */
    /**
     * $whileHidden: the page stays reachable when the public menu is hidden by the subscription
     * (a voucher already issued remains redeemable, ADR-0018 §13).
     */
    protected function page(Request $request, string $slug, Closure $render, bool $whileHidden = false): Response
    {
        $this->boot();
        $tenant = $this->portal->tenant($slug);
        if ($tenant === null) {
            return $this->unavailable(404);
        }

        $locale = $this->portal->locale($request, $tenant);
        if (! $whileHidden && ! $this->portal->visible($tenant)) {
            return $this->unavailable(503, $tenant);
        }

        return $render($tenant, $this->portal->branch($request, $tenant), $locale);
    }

    /** @return list<array{public_id: string, name: string, description: ?string, item_count: int}> */
    private function available(Tenant $tenant, ?Branch $branch, string $locale): array
    {
        $menus = [];
        foreach ($this->availability->resolve($tenant, $branch, now()) as $menu) {
            $view = $this->availability->publicMenu($tenant, $menu->public_id, $branch, $locale, now());
            if ($view !== null && $view['item_count'] > 0) {
                $menus[] = ['public_id' => $view['public_id'], 'name' => $view['name'], 'description' => $view['description'], 'item_count' => $view['item_count']];
            }
        }

        return $menus;
    }

    /**
     * The item as shown in the first available menu that lists it (so hidden, archived and
     * unplaced items, and items of unavailable menus, are not reachable).
     *
     * @return array{item: array<string, mixed>, menu: array<string, mixed>, category: string}|null
     */
    private function findItem(Tenant $tenant, ?Branch $branch, string $locale, string $itemId): ?array
    {
        foreach ($this->availability->resolve($tenant, $branch, now()) as $menu) {
            $view = $this->availability->publicMenu($tenant, $menu->public_id, $branch, $locale, now());
            foreach ($view['categories'] ?? [] as $category) {
                foreach ([$category, ...$category['children']] as $node) {
                    foreach ($node['items'] as $entry) {
                        if ($entry['public_id'] === $itemId) {
                            return ['item' => $entry, 'menu' => $view, 'category' => $node['name']];
                        }
                    }
                }
            }
        }

        return null;
    }

    /** @param  array<string, mixed>  $data */
    protected function view(string $view, Tenant $tenant, ?Branch $branch, string $locale, array $data): Response
    {
        return response()->view($view, $data + [
            'tenant' => $tenant,
            'branch' => $branch,
            'locale' => $locale,
            'brand' => $this->branding->publicBranding(),
            'query' => PublicPortal::query($branch),
            // Offers link in the header (Phase 08, ADR-0018); never breaks the page.
            'offerCount' => $data['offerCount'] ?? rescue(fn (): int => app(CampaignSelectionService::class)->availableOffers($tenant, $branch, now())->count(), 0, report: false),
        ])->withHeaders(['Cache-Control' => 'private, no-cache', 'Vary' => 'Cookie']);
    }

    /** The form must come from this site (Origin, or Referer when a browser omits Origin). */
    protected function sameOrigin(Request $request): bool
    {
        $expected = $request->getSchemeAndHttpHost();
        $origin = $request->headers->get('Origin');
        if (is_string($origin) && $origin !== '' && $origin !== 'null') {
            return hash_equals($expected, rtrim($origin, '/'));
        }
        $referer = $request->headers->get('Referer');

        return is_string($referer) && str_starts_with($referer, $expected.'/');
    }

    protected function unavailable(int $status, ?Tenant $tenant = null): Response
    {
        return response()->view('customer.unavailable', ['restaurant' => $tenant, 'status' => $status], $status)
            ->withHeaders(['X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'no-store']);
    }
}
