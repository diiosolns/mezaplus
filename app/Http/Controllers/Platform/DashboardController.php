<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\PlatformMetricsService;
use App\Services\Platform\PlatformSettingsService;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Platform dashboard (SRS §09.1, ADR-0021 §14): headline figures for those who may see them. */
class DashboardController extends Controller
{
    public function __invoke(PlatformSettingsService $settings, PlatformMetricsService $metrics): View
    {
        $canAnalytics = Gate::allows('platform.analytics.view');

        return view('platform.dashboard', [
            'contact' => $settings->contactDetails(),
            'metrics' => $canAnalytics ? [
                'tenants' => $metrics->tenantsByStatus(),
                'contracted' => $metrics->contractedMonthlyValue(),
                'payments' => $metrics->confirmedPaymentsThisMonth(),
                'activity' => $metrics->activity(30),
            ] : null,
        ]);
    }
}
