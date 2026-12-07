<?php

namespace App\Http\Controllers\Tenant\Menu;

use App\Enums\Restaurant\MediaPurpose;
use App\Exceptions\Restaurant\UnsafeUpload;
use App\Http\Controllers\Controller;
use App\Models\Menu\Menu;
use App\Models\Menu\MenuCategory;
use App\Models\Tenancy\Tenant;
use App\Services\Menu\MenuCategoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** One image per category, re-encoded by MediaService (ADR-0015/0016). */
class MenuCategoryImageController extends Controller
{
    public function __construct(private readonly MenuCategoryService $categories) {}

    public function store(Request $request, Tenant $tenant, Menu $menu, MenuCategory $category): RedirectResponse
    {
        Gate::authorize('update', $menu);
        $data = validator($request->all(), [
            'image' => ['required', 'file', 'max:'.(int) config('media.max_upload_kb')],
        ], [], ['image' => MediaPurpose::Category->label()])->validateWithBag('category_image');

        try {
            $this->categories->replaceImage($category, $data['image'], $request->user());
        } catch (UnsafeUpload $e) {
            throw ValidationException::withMessages(['image' => $e->getMessage()])->errorBag('category_image');
        }

        return back()->with('status', __(':item saved.', ['item' => MediaPurpose::Category->label()]));
    }

    public function destroy(Request $request, Tenant $tenant, Menu $menu, MenuCategory $category): RedirectResponse
    {
        Gate::authorize('update', $menu);
        $this->categories->removeImage($category, $request->user());

        return back()->with('status', __(':item removed.', ['item' => MediaPurpose::Category->label()]));
    }
}
