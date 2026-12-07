<?php

namespace App\Http\Controllers\Tenant;

use App\Enums\Restaurant\MediaPurpose;
use App\Exceptions\Restaurant\UnsafeUpload;
use App\Http\Controllers\Controller;
use App\Models\Tenancy\Tenant;
use App\Services\Restaurant\RestaurantProfileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * SRS §03 branding (branding.manage): the page hosts the Livewire BrandingEditor (colours,
 * theme, layout, font with live preview) and the logo/cover uploads (MediaService checks).
 */
class BrandingController extends Controller
{
    public function __construct(private readonly RestaurantProfileService $profiles) {}

    public function edit(Tenant $tenant): View
    {
        $profile = $this->profiles->profile()->load(['logo', 'cover']);

        return view('tenant.branding.edit', [
            'tenant' => $tenant,
            'profile' => $profile,
            'maxKb' => (int) config('media.max_upload_kb'),
            'rules' => (array) config('media.purposes'),
        ]);
    }

    public function storeImage(Request $request, Tenant $tenant, string $purpose): RedirectResponse
    {
        $purpose = MediaPurpose::from($purpose);
        $data = validator($request->all(), [
            'image' => ['required', 'file', 'max:'.(int) config('media.max_upload_kb')],
            'alt_text' => ['nullable', 'string', 'max:255'],
        ], [], ['image' => $purpose->label()])->validateWithBag($purpose->value);

        try {
            $this->profiles->replaceImage($purpose, $data['image'], $request->user(), $data['alt_text'] ?? null);
        } catch (UnsafeUpload $e) {
            throw ValidationException::withMessages(['image' => $e->getMessage()])->errorBag($purpose->value);
        }

        return back()->with('status', __(':item saved.', ['item' => $purpose->label()]));
    }

    public function destroyImage(Request $request, Tenant $tenant, string $purpose): RedirectResponse
    {
        $purpose = MediaPurpose::from($purpose);
        $this->profiles->removeImage($purpose, $request->user());

        return back()->with('status', __(':item removed.', ['item' => $purpose->label()]));
    }
}
