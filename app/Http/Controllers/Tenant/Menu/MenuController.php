<?php

namespace App\Http\Controllers\Tenant\Menu;

use App\Exceptions\Billing\SubscriptionRestricted;
use App\Exceptions\Menu\MenuNotPublishable;
use App\Exceptions\Menu\MenuRuleViolation;
use App\Http\Controllers\Controller;
use App\Models\Menu\Menu;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Services\Menu\MenuService;
use App\Services\Menu\MenuViewBuilder;
use App\Support\Locales;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** SRS §04 / §07.4 menus: list, details, branches, schedule, lifecycle and preview (ADR-0016). */
class MenuController extends Controller
{
    public function __construct(private readonly MenuService $menus) {}

    public function index(Tenant $tenant): View
    {
        Gate::authorize('viewAny', Menu::class);

        return view('tenant.menus.index', [
            'tenant' => $tenant,
            'menus' => Menu::query()->withCount(['categories', 'branches'])->orderBy('sort_order')->orderBy('id')->get(),
            'canCreate' => Gate::allows('create', Menu::class),
            'canUpdate' => Gate::allows('update', Menu::class),
            'otherLocales' => $this->otherLocales($tenant),
        ]);
    }

    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        Gate::authorize('create', Menu::class);
        $menu = $this->attempt(fn (): Menu => $this->menus->create($this->details($request), $request->user()));

        return redirect()->route('tenant.menus.show', ['tenant' => $tenant, 'menu' => $menu])->with('status', __('Menu created. Add categories and items next.'));
    }

    public function show(Tenant $tenant, Menu $menu): View
    {
        Gate::authorize('view', $menu);
        $menu->load(['translations', 'branches']);

        return view('tenant.menus.show', [
            'tenant' => $tenant,
            'menu' => $menu,
            'check' => $this->menus->publishCheck($menu),
            'week' => $this->menus->scheduleWeek($menu),
            'branches' => Branch::query()->orderBy('name')->get(),
            'otherLocales' => $this->otherLocales($tenant),
            'canUpdate' => Gate::allows('update', $menu),
            'canPublish' => Gate::allows('publish', $menu),
            'canDelete' => Gate::allows('delete', $menu),
            'maxPeriods' => (int) config('menu.max_schedule_periods', 3),
        ]);
    }

    public function update(Request $request, Tenant $tenant, Menu $menu): RedirectResponse
    {
        Gate::authorize('update', $menu);
        $this->attempt(fn () => $this->menus->update($menu, $this->details($request), $request->user()));

        return back()->with('status', __('Menu saved.'));
    }

    public function branches(Request $request, Tenant $tenant, Menu $menu): RedirectResponse
    {
        Gate::authorize('update', $menu);
        $data = $request->validate(['branches' => ['nullable', 'array', 'max:500'], 'branches.*' => ['string', 'max:26']]);
        $this->attempt(fn () => $this->menus->setBranches($menu, $data['branches'] ?? [], $request->user()));

        return back()->with('status', __('Branches saved.'));
    }

    public function schedule(Request $request, Tenant $tenant, Menu $menu): RedirectResponse
    {
        Gate::authorize('update', $menu);
        $data = $request->validate([
            'week' => ['nullable', 'array'],
            'week.*' => ['array', 'max:'.(int) config('menu.max_schedule_periods', 3)],
            'week.*.*.starts' => ['nullable', 'string', 'max:5'],
            'week.*.*.ends' => ['nullable', 'string', 'max:5'],
        ]);
        $week = [];
        foreach ((array) ($data['week'] ?? []) as $day => $periods) {
            $week[$day] = array_values(array_filter((array) $periods, fn ($p): bool => trim((string) ($p['starts'] ?? '')) !== '' || trim((string) ($p['ends'] ?? '')) !== ''));
        }
        $this->attempt(fn () => $this->menus->saveSchedule($menu, array_filter($week), $request->user()), 'schedule');

        return back()->with('status', __('Schedule saved.'));
    }

    public function publish(Request $request, Tenant $tenant, Menu $menu): RedirectResponse
    {
        Gate::authorize('publish', $menu);

        try {
            $this->menus->publish($menu, $request->user());
        } catch (MenuNotPublishable $e) {
            return back()->with('error', __('The menu cannot be published yet: :problems', ['problems' => implode(' ', $e->problems)]));
        } catch (MenuRuleViolation|SubscriptionRestricted $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', __('Menu published. Customers will see it once QR codes are available.'));
    }

    public function transition(Request $request, Tenant $tenant, Menu $menu, string $action): RedirectResponse
    {
        Gate::authorize('publish', $menu);

        try {
            match ($action) {
                'unpublish' => $this->menus->unpublish($menu, $request->user()),
                'archive' => $this->menus->archive($menu, $request->user()),
                'restore' => $this->menus->restore($menu, $request->user()),
                default => abort(404),
            };
        } catch (MenuRuleViolation $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', match ($action) {
            'unpublish' => __('Menu moved back to draft.'),
            'archive' => __('Menu archived.'),
            'restore' => __('Menu restored as a draft.'),
        });
    }

    public function move(Request $request, Tenant $tenant, Menu $menu): RedirectResponse
    {
        Gate::authorize('update', $menu);
        $direction = $request->validate(['direction' => ['required', 'in:up,down']])['direction'] === 'up' ? -1 : 1;
        $ids = Menu::query()->orderBy('sort_order')->orderBy('id')->pluck('public_id')->all();
        $from = array_search($menu->public_id, $ids, true);
        $to = $from + $direction;
        if ($from !== false && isset($ids[$to])) {
            [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];
            $this->menus->reorder($ids, $request->user());
        }

        return back();
    }

    public function destroy(Request $request, Tenant $tenant, Menu $menu): RedirectResponse
    {
        Gate::authorize('delete', $menu);

        try {
            $this->menus->delete($menu, $request->user());
        } catch (MenuRuleViolation $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('tenant.menus.index', $tenant)->with('status', __('Menu deleted. Its items are still in your item library.'));
    }

    /** Staff-only preview: drafts included, any branch, either language (never public). */
    public function preview(Request $request, Tenant $tenant, Menu $menu, MenuViewBuilder $views): View
    {
        Gate::authorize('view', $menu);
        $branches = Branch::query()->orderBy('name')->get();
        $branch = $branches->firstWhere('public_id', (string) $request->query('branch'));
        $locale = Locales::isSupported($request->query('lang')) ? (string) $request->query('lang') : $tenant->locale;

        return view('tenant.menus.preview', [
            'tenant' => $tenant,
            'menu' => $menu,
            'view' => $views->build($menu, $branch, $locale),
            'branches' => $branches,
            'branch' => $branch,
            'locale' => $locale,
        ]);
    }

    /** @return array{name: mixed, description: mixed, translations: mixed} */
    private function details(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:'.(int) config('menu.max_description_length', 1000)],
            'translations' => ['nullable', 'array'],
            'translations.*.name' => ['nullable', 'string', 'max:120'],
            'translations.*.description' => ['nullable', 'string', 'max:'.(int) config('menu.max_description_length', 1000)],
        ]);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $action
     * @return T
     */
    private function attempt(callable $action, string $fallbackField = 'name'): mixed
    {
        try {
            return $action();
        } catch (MenuRuleViolation $e) {
            throw ValidationException::withMessages([$e->field ?? $fallbackField => $e->getMessage()]);
        }
    }

    /** @return array<string, string> */
    private function otherLocales(Tenant $tenant): array
    {
        return array_diff_key(Locales::supported(), [$tenant->locale => true]);
    }
}
