<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\Tenancy\Tenant;
use App\Services\Access\TenantAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Membership switching for people who belong to several restaurants. The URL
 * (/app/{tenant}) is always the source of truth; the session only remembers the last one.
 */
class RestaurantController extends Controller
{
    public function index(Request $request): View
    {
        return view('account.restaurants', [
            'memberships' => $request->user()->activeMemberships()->with('tenant')->get()->sortBy('tenant.name'),
            'current' => $request->session()->get((string) config('tenancy.session_key')),
        ]);
    }

    public function switch(Request $request, string $tenant, TenantAccessService $access): RedirectResponse
    {
        $target = Tenant::query()->where('slug', $tenant)->first();

        abort_if($target === null || $access->activeMembership($request->user(), $target) === null, 404);

        $request->session()->put((string) config('tenancy.session_key'), $target->slug);

        return redirect()->route('tenant.dashboard', $target);
    }
}
