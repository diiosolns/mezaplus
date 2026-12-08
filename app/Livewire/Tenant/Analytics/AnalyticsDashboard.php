<?php

namespace App\Livewire\Tenant\Analytics;

use App\Exceptions\Analytics\ReportRejected;
use App\Livewire\Concerns\TenantAware;
use App\Models\Analytics\ReportExport;
use App\Services\Access\TenantAccessService;
use App\Services\Analytics\ExportService;
use App\Services\Analytics\ReportService;
use App\Services\Analytics\ReportSummary;
use App\Services\Analytics\ReportTables;
use App\Services\Billing\FeatureAccessService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * SRS §10.3 AnalyticsDashboard (ADR-0021 §5–8, §20, §22): the reports page.
 *
 * - Filters: period (7/30/90 days or custom dates), branch and offer; the advanced modal
 *   (Advanced analytics) adds several branches at once and history older than 90 days.
 * - Figures carry their definitions; rates show numerator and denominator.
 * - Report tables (daily, offers, items, QR codes, loyalty, subscription; branch comparison
 *   and staff activity with Advanced analytics) are previewed here and exported through
 *   ReportController (CSV, Excel, PDF) when the plan and the member's permission allow.
 * Everything is limited to the member's branches.
 */
class AnalyticsDashboard extends Component
{
    use TenantAware;

    #[Url(except: '30')]
    public string $period = '30';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    #[Url(except: '')]
    public string $branch = '';

    /** @var list<string> Advanced: several branches. */
    #[Url(except: [])]
    public array $branches = [];

    #[Url(except: '')]
    public string $campaign = '';

    #[Url(except: 'daily')]
    public string $report = 'daily';

    public function mount(): void
    {
        Gate::authorize('reports.view');
    }

    public function updated(string $property): void
    {
        if (! in_array($this->period, ['7', '30', '90', 'custom'], true)) {
            $this->period = '30';
        }
        if (! in_array($this->report, ReportTables::REPORTS, true)) {
            $this->report = 'daily';
        }
        $this->branches = array_values(array_filter($this->branches, 'is_string'));
        if ($property === 'branch' && $this->branch !== '') {
            $this->branches = [];
        }
    }

    public function clearAdvanced(): void
    {
        $this->branches = [];
        if ($this->period === 'custom') {
            $this->period = '30';
        }
    }

    /** @return array{from?: string, to?: string, branches?: list<string>|string, campaign?: string} */
    public function input(): array
    {
        $tz = $this->tenant()->timezone;
        $input = match ($this->period) {
            '7', '30', '90' => ['from' => now($tz)->subDays((int) $this->period - 1)->format('Y-m-d'), 'to' => now($tz)->format('Y-m-d')],
            default => ['from' => $this->from, 'to' => $this->to],
        };
        $input['branches'] = $this->branches !== [] ? $this->branches : ($this->branch !== '' ? [$this->branch] : null);
        $input['campaign'] = $this->campaign;

        return $input;
    }

    public function render(ReportService $reports, ReportSummary $summary, ReportTables $tables, ExportService $exports, TenantAccessService $access): View
    {
        Gate::authorize('reports.view');
        $tenant = $this->tenant();
        $user = auth()->user();
        $advanced = $reports->advanced($tenant);
        $membership = $access->membershipFor($user, $tenant);
        $allowed = $membership === null ? [] : $access->branchIds($membership);
        $branchOptions = DB::table('branches')->where('tenant_id', $tenant->id)
            ->when($allowed !== null, fn ($q) => $q->whereIn('id', $allowed ?: [0]))->orderBy('name')->get(['public_id', 'name']);

        $report = in_array($this->report, ReportTables::REPORTS, true) ? $this->report : 'daily';
        $available = array_values(array_filter(ReportTables::REPORTS, fn (string $r): bool => ($advanced || ! in_array($r, ReportTables::ADVANCED, true))
            && ($r !== 'subscription' || Gate::allows('subscription.view'))));
        if (! in_array($report, $available, true)) {
            $report = 'daily';
        }

        $error = null;
        $data = $table = $filters = null;
        try {
            $filters = $reports->filters($tenant, $user, $this->input());
            $data = $summary->build($tenant, $filters);
            $table = $tables->build($tenant, $filters, $report);
        } catch (ReportRejected $e) {
            $error = $e->getMessage();
        }

        return view('livewire.tenant.analytics.analytics-dashboard', [
            'tenant' => $tenant,
            'advanced' => $advanced,
            'filters' => $filters,
            'data' => $data,
            'table' => $table,
            'reportKey' => $report,
            'reports' => $available,
            'error' => $error,
            'branchOptions' => $branchOptions,
            'allBranches' => $allowed === null,
            'campaigns' => DB::table('campaigns')->where('tenant_id', $tenant->id)->whereNull('archived_at')->orderByDesc('starts_at')->limit(100)->get(['public_id', 'name']),
            'canExport' => $exports->allowed($tenant, $user, $report),
            'exportFeature' => app(FeatureAccessService::class)->enabled($tenant, 'reports.export'),
            'recentExports' => ReportExport::query()->where('user_id', $user->id)->where('tenant_id', $tenant->id)
                ->where('created_at', '>=', now()->subDay())->latest('id')->limit(5)->get(),
            'loyalty' => $filters !== null ? $reports->loyalty($tenant, $filters) : [],
            'staffNote' => $filters !== null && ! $filters->wholeRestaurant(),
        ]);
    }
}
