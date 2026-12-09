<?php

namespace App\Http\Controllers\Platform;

use App\Exceptions\Platform\PlatformOperationRejected;
use App\Http\Controllers\Controller;
use App\Models\Tenancy\Tenant;
use App\Services\Audit\AuditLogQuery;
use App\Services\Operations\BackupService;
use App\Services\Operations\LogSummaryService;
use App\Services\Platform\JobHealthService;
use App\Services\Platform\PlatformMetricsService;
use App\Services\Platform\ScheduledTaskMonitor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Platform analytics, audit log and job health (SRS §09.1, ADR-0021 §14, §17, §18).
 * No customer data on any of these screens.
 */
class OperationsController extends Controller
{
    public function analytics(PlatformMetricsService $metrics): View
    {
        Gate::authorize('platform.analytics.view');

        return view('platform.analytics', [
            'tenants' => $metrics->tenantsByStatus(),
            'subscriptions' => $metrics->subscriptions(),
            'contracted' => $metrics->contractedMonthlyValue(),
            'payments' => $metrics->confirmedPaymentsThisMonth(),
            'usage' => $metrics->usage(30),
            'activity' => $metrics->activity(30),
            'daily' => $metrics->dailyUsage(30),
        ]);
    }

    public function auditLogs(Request $request, AuditLogQuery $query): View
    {
        Gate::authorize('platform.audit.view');
        $tenantId = null;
        $slug = $request->query('tenant');
        if (is_string($slug) && $slug !== '') {
            $tenantId = (int) (Tenant::query()->where('slug', $slug)->value('id') ?? -1);
        }
        $logs = $query->search($tenantId === -1 ? 0 : $tenantId, $request->only(['action', 'actor', 'from', 'to']), (string) config('mezaplus.display_timezone'), platform: true);

        return view('audit.index', [
            'logs' => $logs,
            'timezone' => (string) config('mezaplus.display_timezone'),
            'layout' => 'layouts.platform',
            'platform' => true,
            'tenantNames' => Tenant::query()->whereIn('id', collect($logs->items())->pluck('tenant_id')->filter()->unique())->pluck('name', 'id'),
        ]);
    }

    public function health(ScheduledTaskMonitor $tasks, JobHealthService $jobs, BackupService $backups, LogSummaryService $logs): View
    {
        Gate::authorize('platform.health.view');

        return view('platform.health', [
            'backup' => $backups->status(),
            'logErrors' => $logs->lastDay(),
            'tasks' => $tasks->status(),
            'backlog' => $jobs->backlog(),
            'failed' => $jobs->failed(),
            'failedCount' => $jobs->failedCount(),
            'canManage' => Gate::allows('platform.jobs.manage'),
        ]);
    }

    public function retry(Request $request, string $uuid, JobHealthService $jobs): RedirectResponse
    {
        Gate::authorize('platform.jobs.manage');

        return $this->job(fn () => $jobs->retry($uuid, $request->user()), __('The job was put back on the queue.'));
    }

    public function forget(Request $request, string $uuid, JobHealthService $jobs): RedirectResponse
    {
        Gate::authorize('platform.jobs.manage');

        return $this->job(fn () => $jobs->forget($uuid, $request->user()), __('The failed job was deleted.'));
    }

    private function job(\Closure $action, string $done): RedirectResponse
    {
        try {
            $action();
        } catch (PlatformOperationRejected $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', $done);
    }
}
