<?php

namespace App\Livewire\Tenant\Analytics;

use App\Exceptions\Analytics\ReportRejected;
use App\Livewire\Concerns\TenantAware;
use App\Services\Analytics\ReportService;
use App\Services\Analytics\ReportSummary;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;

/**
 * SRS §10.3 DashboardMetrics (ADR-0021 §22): the last 7 or 30 days on the workspace
 * dashboard, within the member's branch scope. Needs reports.view.
 */
class DashboardMetrics extends Component
{
    use TenantAware;

    public int $days = 7;

    public function mount(): void
    {
        Gate::authorize('reports.view');
    }

    public function updatedDays(): void
    {
        $this->days = in_array($this->days, [7, 30], true) ? $this->days : 7;
    }

    public function render(ReportService $reports, ReportSummary $summary): View
    {
        Gate::authorize('reports.view');
        $tenant = $this->tenant();
        $days = in_array($this->days, [7, 30], true) ? $this->days : 7;
        try {
            $filters = $reports->filters($tenant, auth()->user(), ['from' => now($tenant->timezone)->subDays($days - 1)->format('Y-m-d')]);
            $data = $summary->build($tenant, $filters);
            $error = null;
        } catch (ReportRejected $e) {
            $data = null;
            $filters = null;
            $error = $e->getMessage();
        }

        return view('livewire.tenant.analytics.dashboard-metrics', ['data' => $data, 'filters' => $filters, 'error' => $error, 'tenant' => $tenant]);
    }
}
