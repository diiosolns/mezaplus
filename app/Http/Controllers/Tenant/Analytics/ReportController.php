<?php

namespace App\Http\Controllers\Tenant\Analytics;

use App\Enums\Analytics\ExportFormat;
use App\Exceptions\Analytics\ReportRejected;
use App\Http\Controllers\Controller;
use App\Models\Analytics\ReportExport;
use App\Models\Tenancy\Tenant;
use App\Services\Analytics\ExportService;
use App\Services\Analytics\ReportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Reports (SRS §09.2 reports.index, ADR-0021 §5–8, §22). The page is the Livewire
 * AnalyticsDashboard; exports are plain form posts so the browser downloads the file.
 * Filters are resolved again here against the member's branches and plan.
 */
class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports, private readonly ExportService $exports) {}

    public function index(Tenant $tenant): View
    {
        Gate::authorize('reports.view');

        return view('tenant.reports.index', ['tenant' => $tenant]);
    }

    public function export(Request $request, Tenant $tenant): RedirectResponse|BinaryFileResponse
    {
        Gate::authorize('reports.export');
        $format = ExportFormat::tryFrom((string) $request->input('format'));
        if ($format === null) {
            return back()->withErrors(['export' => __('Choose CSV, Excel or PDF.')]);
        }
        try {
            $filters = $this->reports->filters($tenant, $request->user(), $request->only(['from', 'to', 'branches', 'campaign']));
            $result = $this->exports->export($tenant, $request->user(), (string) $request->input('report'), $format, $filters);
        } catch (ReportRejected $e) {
            return back()->withErrors(['export' => $e->getMessage()]);
        }
        if ($result['type'] === 'queued') {
            return back()->with('status', __('Your export is being prepared. It will appear under "Your exports" and stays available for 24 hours.'));
        }

        return response()->download($result['path'], $result['name'], [
            'Content-Type' => $result['mime'],
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ])->setPrivate()->deleteFileAfterSend();
    }

    public function download(Request $request, Tenant $tenant, ReportExport $export): BinaryFileResponse|RedirectResponse
    {
        Gate::authorize('reports.export');
        try {
            $file = $this->exports->download($tenant, $request->user(), $export);
        } catch (ReportRejected) {
            abort(404);
        }

        return response()->download($file['path'], $file['name'], [
            'Content-Type' => $file['mime'], 'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff',
        ])->setPrivate();
    }
}
