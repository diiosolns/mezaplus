<?php

namespace App\Http\Controllers\Tenant\Qr;

use App\Enums\Qr\QrCodeStatus;
use App\Enums\Qr\QrCodeType;
use App\Enums\Tenancy\BranchStatus;
use App\Exceptions\Billing\QuotaExceeded;
use App\Exceptions\Billing\SubscriptionRestricted;
use App\Exceptions\Qr\QrRuleViolation;
use App\Http\Controllers\Controller;
use App\Models\Qr\QrCode;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Services\Billing\FeatureAccessService;
use App\Services\Qr\QRCodeExportService;
use App\Services\Qr\QRCodeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Workspace QR codes (SRS §09.2 qr-codes.*, ADR-0017): list with scan counts, create and
 * edit (Livewire QRCodeGenerator), downloads (PNG/SVG/PDF and a branch sheet),
 * deactivate/reactivate, and table codes for a whole branch. Branch scope via QrCodePolicy.
 */
class QrCodeController extends Controller
{
    public function __construct(
        private readonly QRCodeService $codes,
        private readonly QRCodeExportService $exports,
    ) {}

    public function index(Request $request, Tenant $tenant, FeatureAccessService $features): View
    {
        Gate::authorize('viewAny', QrCode::class);
        $user = $request->user();
        $branchIds = Gate::getPolicyFor(QrCode::class)->visibleBranchIds($user);
        $branches = Branch::query()->when($branchIds !== null, fn ($q) => $q->whereIn('id', $branchIds ?: [0]))->orderBy('name')->get();

        $filters = [
            'status' => in_array($request->query('status'), ['active', 'inactive'], true) ? $request->query('status') : '',
            'branch' => (string) $request->query('branch', ''),
            'search' => mb_substr(trim((string) $request->query('search', '')), 0, 80),
        ];
        $since = now()->subDays(30);

        $codes = QrCode::query()
            ->with(['branch', 'table', 'campaign'])
            ->withCount(['scans', 'scans as recent_scans_count' => fn ($q) => $q->where('scanned_at', '>=', $since)])
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds ?: [0]))
            ->when($filters['status'] !== '', fn ($q) => $q->where('status', $filters['status']))
            ->when($filters['branch'] !== '', fn ($q) => $q->whereIn('branch_id', $branches->where('public_id', $filters['branch'])->modelKeys() ?: [0]))
            ->when($filters['search'] !== '', fn ($q) => $q->where('name', 'like', '%'.addcslashes($filters['search'], '%_\\').'%'))
            ->orderBy('status')->orderBy('name')
            ->paginate(25)->withQueryString();

        return view('tenant.qr-codes.index', [
            'tenant' => $tenant,
            'codes' => $codes,
            'branches' => $branches,
            'filters' => $filters,
            'limit' => $features->limit($tenant, QRCodeService::LIMIT),
            'usage' => $features->usage($tenant, QRCodeService::LIMIT),
            'canCreate' => Gate::allows('create', QrCode::class),
            'tableBranches' => $branches->where('status', BranchStatus::Active)
                ->filter(fn (Branch $b): bool => Gate::allows('create', [QrCode::class, QrCodeType::Table, $b])),
        ]);
    }

    public function create(Tenant $tenant): View
    {
        Gate::authorize('create', QrCode::class);

        return view('tenant.qr-codes.form', ['tenant' => $tenant, 'code' => null]);
    }

    public function edit(Tenant $tenant, QrCode $qr): View
    {
        Gate::authorize('update', $qr);

        return view('tenant.qr-codes.form', ['tenant' => $tenant, 'code' => $qr]);
    }

    /** SRS qr-codes.download: ?format=png|svg|pdf, &size=512|1024|2048, &paper=a6|a5. */
    public function download(Request $request, Tenant $tenant, QrCode $qr): Response
    {
        Gate::authorize('download', $qr);
        $qr->loadMissing(['branch', 'table']);
        $format = (string) $request->query('format', 'png');

        [$body, $type, $extension] = match ($format) {
            'png' => [$this->exports->png($qr, $this->option($request, 'size', QRCodeExportService::PNG_SIZES, 1024)), 'image/png', 'png'],
            'svg' => [$this->exports->svg($qr), 'image/svg+xml', 'svg'],
            'pdf' => [$this->exports->pdf($qr, $this->option($request, 'paper', array_keys(QRCodeExportService::PAPERS), 'a6')), 'application/pdf', 'pdf'],
            default => abort(404),
        };

        return $this->file($body, $type, $this->exports->filename($qr, $extension));
    }

    /** A4 sheet of the branch's active table codes (6 per page). */
    public function sheet(Request $request, Tenant $tenant, Branch $branch): Response
    {
        Gate::authorize('downloadBranch', [QrCode::class, $branch]);
        $codes = QrCode::query()->with(['branch', 'table'])->where('branch_id', $branch->id)->whereNotNull('table_id')
            ->where('status', QrCodeStatus::Active->value)->get()
            ->sortBy(fn (QrCode $c): string => (string) $c->table?->table_number, SORT_NATURAL | SORT_FLAG_CASE)->values();

        return $this->file($this->exports->sheet($codes, $branch->name), 'application/pdf', 'qr-tables-'.$branch->slug.'.pdf');
    }

    public function status(Request $request, Tenant $tenant, QrCode $qr): RedirectResponse
    {
        Gate::authorize('deactivate', $qr);
        $active = $request->boolean('active');

        try {
            $active ? $this->codes->activate($qr, $request->user()) : $this->codes->deactivate($qr, $request->user());
        } catch (QuotaExceeded|SubscriptionRestricted|QrRuleViolation $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', $active ? __('QR code activated.') : __('QR code deactivated. Scanning it now shows a "not available" page.'));
    }

    public function tables(Request $request, Tenant $tenant): RedirectResponse
    {
        $branch = Branch::query()->where('public_id', (string) $request->input('branch'))->firstOrFail();
        Gate::authorize('create', [QrCode::class, QrCodeType::Table, $branch]);

        try {
            $count = $this->codes->generateForTables($branch, null, $request->user());
        } catch (QuotaExceeded|SubscriptionRestricted|QrRuleViolation $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', $count === 0
            ? __('Every active table of :branch already has a QR code.', ['branch' => $branch->name])
            : trans_choice('{1} :count table QR code created for :branch.|[2,*] :count table QR codes created for :branch.', $count, ['count' => $count, 'branch' => $branch->name]));
    }

    /** @param  list<int|string>  $allowed */
    private function option(Request $request, string $key, array $allowed, int|string $default): int|string
    {
        $value = $request->query($key, (string) $default);
        foreach ($allowed as $option) {
            if ((string) $option === $value) {
                return $option;
            }
        }
        abort(404);
    }

    private function file(string $body, string $type, string $filename): Response
    {
        return response($body, 200, [
            'Content-Type' => $type,
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
