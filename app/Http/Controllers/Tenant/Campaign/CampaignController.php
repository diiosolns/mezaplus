<?php

namespace App\Http\Controllers\Tenant\Campaign;

use App\Enums\Campaign\CampaignStatus;
use App\Exceptions\Billing\QuotaExceeded;
use App\Exceptions\Billing\SubscriptionRestricted;
use App\Exceptions\Campaign\CampaignRuleViolation;
use App\Exceptions\Restaurant\UnsafeUpload;
use App\Http\Controllers\Controller;
use App\Models\Campaign\Campaign;
use App\Models\Campaign\CouponRedemption;
use App\Models\Qr\QrCode;
use App\Models\Tenancy\Tenant;
use App\Services\Billing\FeatureAccessService;
use App\Services\Campaign\CampaignService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Workspace campaigns (SRS §09.2 campaigns.*, ADR-0018): list, create and edit (Livewire
 * CampaignBuilder), publish, pause, resume, end, archive and the offer banner. Managing needs
 * all-branch scope (CampaignPolicy); every change goes through CampaignService.
 */
class CampaignController extends Controller
{
    public function __construct(private readonly CampaignService $campaigns) {}

    public function index(Request $request, Tenant $tenant, FeatureAccessService $features): View
    {
        Gate::authorize('viewAny', Campaign::class);
        $status = CampaignStatus::tryFrom((string) $request->query('status', ''));

        $campaigns = Campaign::query()->with(['reward.rewardItem', 'limits'])
            ->when($status !== null, fn ($q) => $q->where('status', $status->value), fn ($q) => $q->where('status', '!=', CampaignStatus::Archived->value))
            ->orderByRaw("FIELD(status, 'active', 'scheduled', 'paused', 'draft', 'ended', 'archived')")
            ->orderByDesc('priority')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        return view('tenant.campaigns.index', [
            'tenant' => $tenant,
            'campaigns' => $campaigns,
            'status' => $status,
            'canCreate' => Gate::allows('create', Campaign::class),
            'limit' => $features->limit($tenant, CampaignService::LIMIT),
            'usage' => $features->usage($tenant, CampaignService::LIMIT),
        ]);
    }

    public function create(Tenant $tenant): View
    {
        Gate::authorize('create', Campaign::class);

        return view('tenant.campaigns.form', ['tenant' => $tenant, 'campaign' => null]);
    }

    public function show(Tenant $tenant, Campaign $campaign): View
    {
        Gate::authorize('view', $campaign);
        $campaign->load(['reward.rewardItem', 'rules', 'schedules', 'limits', 'branches', 'menuItems', 'categories', 'banner']);

        $counts = DB::table('coupons')->where('campaign_id', $campaign->id)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $totals = CouponRedemption::query()->where('campaign_id', $campaign->id)->whereNull('reversed_at')
            ->selectRaw('count(*) as redemptions, coalesce(sum(discount_amount), 0) as discount, coalesce(sum(purchase_amount), 0) as purchases')->first();

        return view('tenant.campaigns.show', [
            'tenant' => $tenant,
            'campaign' => $campaign,
            'problems' => $campaign->status === CampaignStatus::Draft ? $this->campaigns->problems($campaign) : [],
            'counts' => $counts,
            'totals' => $totals,
            'qrCodes' => QrCode::query()->where('campaign_id', $campaign->id)->orderBy('name')->get(),
            'recent' => CouponRedemption::query()->with(['branch', 'redeemer', 'coupon'])->where('campaign_id', $campaign->id)->latest('redeemed_at')->limit(10)->get(),
        ]);
    }

    public function edit(Tenant $tenant, Campaign $campaign): View|RedirectResponse
    {
        Gate::authorize('update', $campaign);
        if (in_array($campaign->status, [CampaignStatus::Ended, CampaignStatus::Archived], true)) {
            return redirect()->route('tenant.campaigns.show', [$tenant, $campaign])->with('error', __('An ended campaign cannot be changed.'));
        }

        return view('tenant.campaigns.form', ['tenant' => $tenant, 'campaign' => $campaign]);
    }

    public function publish(Request $request, Tenant $tenant, Campaign $campaign): RedirectResponse
    {
        Gate::authorize('publish', $campaign);

        return $this->act(fn () => $this->campaigns->publish($campaign, $request->user()), __('Campaign published. Customers can now see the offer.'));
    }

    public function pause(Request $request, Tenant $tenant, Campaign $campaign): RedirectResponse
    {
        Gate::authorize('pause', $campaign);

        return $this->act(fn () => $this->campaigns->pause($campaign, $request->user()), __('Campaign paused. No new vouchers; vouchers already claimed can still be used until they expire.'));
    }

    public function resume(Request $request, Tenant $tenant, Campaign $campaign): RedirectResponse
    {
        Gate::authorize('pause', $campaign);

        return $this->act(fn () => $this->campaigns->resume($campaign, $request->user()), __('Campaign resumed.'));
    }

    public function end(Request $request, Tenant $tenant, Campaign $campaign): RedirectResponse
    {
        Gate::authorize('pause', $campaign);

        return $this->act(fn () => $this->campaigns->end($campaign, $request->user()), __('Campaign ended. Vouchers already claimed can still be used until they expire.'));
    }

    public function archive(Request $request, Tenant $tenant, Campaign $campaign): RedirectResponse
    {
        Gate::authorize('archive', $campaign);

        return $this->act(fn () => $this->campaigns->archive($campaign, $request->user()), __('Campaign archived.'));
    }

    public function storeBanner(Request $request, Tenant $tenant, Campaign $campaign): RedirectResponse
    {
        Gate::authorize('update', $campaign);
        $request->validate(['banner' => ['required', 'file', 'max:'.(int) config('media.max_upload_kb', 5120)]]);

        try {
            $this->campaigns->setBanner($campaign, $request->file('banner'), $request->user());
        } catch (UnsafeUpload|CampaignRuleViolation $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', __('Banner saved.'));
    }

    public function destroyBanner(Request $request, Tenant $tenant, Campaign $campaign): RedirectResponse
    {
        Gate::authorize('update', $campaign);

        return $this->act(fn () => $this->campaigns->removeBanner($campaign, $request->user()), __('Banner removed.'));
    }

    private function act(callable $action, string $message): RedirectResponse
    {
        try {
            $action();
        } catch (CampaignRuleViolation|QuotaExceeded|SubscriptionRestricted $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', $message);
    }
}
