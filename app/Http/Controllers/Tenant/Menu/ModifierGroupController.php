<?php

namespace App\Http\Controllers\Tenant\Menu;

use App\Enums\Menu\OptionStatus;
use App\Exceptions\Menu\MenuRuleViolation;
use App\Http\Controllers\Controller;
use App\Models\Menu\MenuItem;
use App\Models\Menu\ModifierGroup;
use App\Models\Tenancy\Tenant;
use App\Services\Menu\ModifierGroupService;
use App\Support\Locales;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Reusable modifier groups ("Choose a sauce", "Extras") with options and extra prices
 * (ADR-0016). Min/max selections are shown to customers; ordering arrives in a later phase.
 */
class ModifierGroupController extends Controller
{
    public function __construct(private readonly ModifierGroupService $groups) {}

    public function index(Tenant $tenant): View
    {
        Gate::authorize('viewAny', MenuItem::class);

        return view('tenant.modifier-groups.index', [
            'tenant' => $tenant,
            'groups' => ModifierGroup::query()->with('options')->withCount('items')->orderBy('name')->get(),
            'canUpdate' => Gate::allows('update', MenuItem::class),
        ]);
    }

    public function create(Tenant $tenant): View
    {
        Gate::authorize('update', MenuItem::class);

        return $this->form($tenant, null);
    }

    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        Gate::authorize('update', MenuItem::class);
        $this->save($request, null);

        return redirect()->route('tenant.modifier-groups.index', $tenant)->with('status', __('Modifier group saved.'));
    }

    public function edit(Tenant $tenant, ModifierGroup $group): View
    {
        Gate::authorize('update', MenuItem::class);

        return $this->form($tenant, $group->load('options'));
    }

    public function update(Request $request, Tenant $tenant, ModifierGroup $group): RedirectResponse
    {
        Gate::authorize('update', MenuItem::class);
        $this->save($request, $group);

        return redirect()->route('tenant.modifier-groups.index', $tenant)->with('status', __('Modifier group saved.'));
    }

    public function destroy(Request $request, Tenant $tenant, ModifierGroup $group): RedirectResponse
    {
        Gate::authorize('update', MenuItem::class);

        try {
            $this->groups->delete($group, $request->user());
        } catch (MenuRuleViolation $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('tenant.modifier-groups.index', $tenant)->with('status', __('Modifier group deleted.'));
    }

    private function form(Tenant $tenant, ?ModifierGroup $group): View
    {
        $max = (int) config('menu.max_options_per_group', 20);

        return view('tenant.modifier-groups.form', [
            'tenant' => $tenant,
            'group' => $group,
            'rows' => min($max, max(5, ($group?->options->count() ?? 0) + 3)),
            'otherLocales' => array_diff_key(Locales::supported(), [$tenant->locale => true]),
            'statuses' => OptionStatus::cases(),
        ]);
    }

    private function save(Request $request, ?ModifierGroup $group): void
    {
        $max = (int) config('menu.max_options_per_group', 20);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'translations' => ['nullable', 'array'],
            'translations.*' => ['nullable', 'string', 'max:80'],
            'min_selection' => ['required', 'integer', 'min:0', 'max:'.$max],
            'max_selection' => ['required', 'integer', 'min:1', 'max:'.$max],
            'status' => ['required', 'string'],
            'options' => ['required', 'array', 'max:'.$max],
            'options.*.public_id' => ['nullable', 'string', 'max:26'],
            'options.*.name' => ['nullable', 'string', 'max:80'],
            'options.*.translations' => ['nullable', 'array'],
            'options.*.translations.*' => ['nullable', 'string', 'max:80'],
            'options.*.additional_price' => ['nullable', 'string', 'max:20'],
            'options.*.status' => ['nullable', 'string'],
        ]);

        try {
            $this->groups->save($group, $data, $request->user());
        } catch (MenuRuleViolation $e) {
            throw ValidationException::withMessages([$e->field ?? 'name' => $e->getMessage()]);
        }
    }
}
