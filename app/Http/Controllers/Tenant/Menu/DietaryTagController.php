<?php

namespace App\Http\Controllers\Tenant\Menu;

use App\Exceptions\Menu\MenuRuleViolation;
use App\Http\Controllers\Controller;
use App\Models\Menu\DietaryTag;
use App\Models\Menu\MenuItem;
use App\Models\Tenancy\Tenant;
use App\Services\Menu\DietaryTagService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** The restaurant's own dietary tags next to the defaults (ADR-0016). */
class DietaryTagController extends Controller
{
    public function __construct(private readonly DietaryTagService $tags) {}

    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        Gate::authorize('update', MenuItem::class);
        $data = $request->validateWithBag('tags', [
            'tag_name' => ['required', 'string', 'max:60'],
            'tag_translations' => ['nullable', 'array'],
            'tag_translations.*' => ['nullable', 'string', 'max:60'],
        ]);

        try {
            $this->tags->create(['name' => $data['tag_name'], 'translations' => $data['tag_translations'] ?? []], $request->user());
        } catch (MenuRuleViolation $e) {
            throw ValidationException::withMessages(['tag_name' => $e->getMessage()])->errorBag('tags');
        }

        return back()->with('status', __('Dietary tag added.'));
    }

    public function destroy(Request $request, Tenant $tenant, DietaryTag $tag): RedirectResponse
    {
        Gate::authorize('update', MenuItem::class);

        try {
            $this->tags->delete($tag, $request->user());
        } catch (MenuRuleViolation $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', __('Dietary tag deleted.'));
    }
}
