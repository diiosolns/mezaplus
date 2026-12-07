<?php

namespace App\Http\Controllers\Tenant\Menu;

use App\Enums\Menu\MenuItemStatus;
use App\Enums\Restaurant\MediaPurpose;
use App\Exceptions\Billing\QuotaExceeded;
use App\Exceptions\Billing\SubscriptionRestricted;
use App\Exceptions\Menu\MenuRuleViolation;
use App\Exceptions\Restaurant\UnsafeUpload;
use App\Http\Controllers\Controller;
use App\Models\Menu\MenuItem;
use App\Models\Menu\MenuItemImage;
use App\Models\Tenancy\Tenant;
use App\Services\Billing\FeatureAccessService;
use App\Services\Menu\DietaryTagService;
use App\Services\Menu\MenuItemService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The restaurant's item library (ADR-0016): items are shared by every menu. Lists, status
 * changes (archive frees a place in the plan, restore needs one), duplicate, delete
 * (archived only) and photos. The item form itself is the MenuItemForm Livewire component.
 */
class MenuItemController extends Controller
{
    public function __construct(private readonly MenuItemService $items) {}

    public function index(Request $request, Tenant $tenant, FeatureAccessService $features, DietaryTagService $tags): View
    {
        Gate::authorize('viewAny', MenuItem::class);
        $search = trim((string) $request->query('q', ''));
        $status = MenuItemStatus::tryFrom((string) $request->query('status', ''));

        return view('tenant.menu-items.index', [
            'tenant' => $tenant,
            'items' => MenuItem::query()
                ->with(['images.media', 'categories.menu'])->withCount('variants')
                ->when($search !== '', fn ($q) => $q->where('name', 'like', '%'.addcslashes($search, '%_\\').'%'))
                ->when($status !== null, fn ($q) => $q->where('status', $status->value), fn ($q) => $q->where('status', '!=', MenuItemStatus::Archived->value))
                ->orderBy('name')->paginate(30)->withQueryString(),
            'search' => $search,
            'status' => $status,
            'statuses' => MenuItemStatus::cases(),
            'used' => $features->usage($tenant, MenuItemService::LIMIT),
            'limit' => $features->limit($tenant, MenuItemService::LIMIT),
            'tags' => $tags->all(),
            'canCreate' => Gate::allows('create', MenuItem::class),
            'canUpdate' => Gate::allows('update', MenuItem::class),
            'canDelete' => Gate::allows('delete', MenuItem::class),
        ]);
    }

    public function create(Tenant $tenant): View
    {
        Gate::authorize('create', MenuItem::class);

        return view('tenant.menu-items.form', ['tenant' => $tenant, 'item' => null]);
    }

    public function edit(Tenant $tenant, MenuItem $item): View
    {
        Gate::authorize('update', $item);
        $item->load('images.media');

        return view('tenant.menu-items.form', [
            'tenant' => $tenant,
            'item' => $item,
            'maxImages' => MenuItem::MAX_IMAGES,
            'maxKb' => (int) config('media.max_upload_kb'),
            'rules' => (array) config('media.purposes.menu_item'),
        ]);
    }

    public function status(Request $request, Tenant $tenant, MenuItem $item): RedirectResponse
    {
        Gate::authorize('update', $item);
        $status = MenuItemStatus::from($request->validate(['status' => ['required', Rule::enum(MenuItemStatus::class)]])['status']);

        try {
            $this->items->setStatus($item, $status, $request->user());
        } catch (QuotaExceeded|SubscriptionRestricted|MenuRuleViolation $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', __('Item is now :status.', ['status' => mb_strtolower($status->label())]));
    }

    public function duplicate(Request $request, Tenant $tenant, MenuItem $item): RedirectResponse
    {
        Gate::authorize('create', MenuItem::class);

        try {
            $copy = $this->items->duplicate($item, $request->user());
        } catch (QuotaExceeded|SubscriptionRestricted|MenuRuleViolation $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('tenant.menu-items.edit', ['tenant' => $tenant, 'item' => $copy])
            ->with('status', __('Copy created and hidden from customers. Check it, then make it active.'));
    }

    public function destroy(Request $request, Tenant $tenant, MenuItem $item): RedirectResponse
    {
        Gate::authorize('delete', $item);

        try {
            $this->items->delete($item, $request->user());
        } catch (MenuRuleViolation $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('tenant.menu-items.index', ['tenant' => $tenant, 'status' => MenuItemStatus::Archived->value])->with('status', __('Item deleted.'));
    }

    public function storeImage(Request $request, Tenant $tenant, MenuItem $item): RedirectResponse
    {
        Gate::authorize('update', $item);
        $data = validator($request->all(), [
            'image' => ['required', 'file', 'max:'.(int) config('media.max_upload_kb')],
            'alt_text' => ['nullable', 'string', 'max:255'],
        ], [], ['image' => MediaPurpose::MenuItem->label()])->validateWithBag('images');

        try {
            $this->items->addImage($item, $data['image'], $request->user(), $data['alt_text'] ?? null);
        } catch (UnsafeUpload|MenuRuleViolation $e) {
            throw ValidationException::withMessages(['image' => $e->getMessage()])->errorBag('images');
        }

        return back()->with('status', __(':item saved.', ['item' => MediaPurpose::MenuItem->label()]));
    }

    public function primaryImage(Request $request, Tenant $tenant, MenuItem $item, MenuItemImage $image): RedirectResponse
    {
        Gate::authorize('update', $item);
        abort_unless($image->menu_item_id === $item->id, 404);
        $this->items->makePrimaryImage($item, $image, $request->user());

        return back()->with('status', __('Main photo changed.'));
    }

    public function destroyImage(Request $request, Tenant $tenant, MenuItem $item, MenuItemImage $image): RedirectResponse
    {
        Gate::authorize('update', $item);
        abort_unless($image->menu_item_id === $item->id, 404);
        $this->items->removeImage($item, $image, $request->user());

        return back()->with('status', __(':item removed.', ['item' => MediaPurpose::MenuItem->label()]));
    }
}
