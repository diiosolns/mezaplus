<?php

namespace App\Http\Controllers\Tenant;

use App\Enums\Restaurant\SocialPlatform;
use App\Exceptions\Restaurant\RestaurantRuleViolation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\UpdateRestaurantProfileRequest;
use App\Models\Tenancy\Tenant;
use App\Services\Restaurant\RestaurantProfileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** SRS §03 restaurant configuration: profile, contacts, timezone and social links (settings.manage). */
class RestaurantSettingsController extends Controller
{
    public function __construct(private readonly RestaurantProfileService $profiles) {}

    public function edit(Tenant $tenant): View
    {
        return view('tenant.settings.edit', [
            'tenant' => $tenant,
            'profile' => $this->profiles->profile(),
            'links' => $this->profiles->socialLinks(),
            'platforms' => SocialPlatform::cases(),
            'timezones' => self::timezones(),
        ]);
    }

    public function updateProfile(UpdateRestaurantProfileRequest $request, Tenant $tenant): RedirectResponse
    {
        try {
            $this->profiles->update($request->validated(), $request->user());
        } catch (RestaurantRuleViolation $e) {
            throw ValidationException::withMessages([$e->field ?? 'display_name' => $e->getMessage()]);
        }

        return back()->with('status', __('Restaurant details saved.'));
    }

    public function updateSocial(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate([
            'social' => ['nullable', 'array:'.implode(',', array_column(SocialPlatform::cases(), 'value'))],
            'social.*' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $this->profiles->saveSocialLinks($data['social'] ?? [], $request->user());
        } catch (RestaurantRuleViolation $e) {
            throw ValidationException::withMessages([$e->field ?? 'social' => $e->getMessage()]);
        }

        return back()->with('status', __('Social links saved.'));
    }

    /** @return list<string> African zones first, then the rest (valid IANA names only). */
    public static function timezones(): array
    {
        $all = timezone_identifiers_list();

        return array_values(array_unique(array_merge(
            array_values(array_filter($all, fn (string $z): bool => str_starts_with($z, 'Africa/'))),
            $all,
        )));
    }

    /** @return list<mixed> */
    public static function timezoneRule(): array
    {
        return ['required', 'string', Rule::in(timezone_identifiers_list())];
    }
}
