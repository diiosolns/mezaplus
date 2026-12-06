<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenancy\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** SRS §09.2 tenant.dashboard. Metrics arrive with later modules (Phase 10). */
class DashboardController extends Controller
{
    public function home(Tenant $tenant): RedirectResponse
    {
        return redirect()->route('tenant.dashboard', $tenant);
    }

    public function show(Tenant $tenant): View
    {
        Gate::authorize('dashboard.view');

        return view('tenant.dashboard', ['tenant' => $tenant]);
    }
}
