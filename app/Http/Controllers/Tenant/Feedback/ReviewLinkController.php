<?php

namespace App\Http\Controllers\Tenant\Feedback;

use App\Enums\Feedback\ReviewProvider;
use App\Exceptions\Feedback\FeedbackRejected;
use App\Http\Controllers\Controller;
use App\Models\Feedback\ReviewLink;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Services\Feedback\FeedbackService;
use App\Services\Feedback\ReviewLinkService;
use App\Services\Tenancy\TenantSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Review links and feedback settings (ADR-0021 §11, §19). Needs settings.manage. */
class ReviewLinkController extends Controller
{
    public function __construct(private readonly ReviewLinkService $links) {}

    public function index(Tenant $tenant, TenantSettingsService $settings): View
    {
        $notify = $settings->get(FeedbackService::SETTING_NOTIFY);

        return view('tenant.feedback.links', [
            'tenant' => $tenant,
            'links' => ReviewLink::query()->with('branch')->orderByRaw('branch_id IS NOT NULL')->orderBy('sort_order')->orderBy('id')->get(),
            'providers' => ReviewProvider::cases(),
            'branches' => Branch::query()->orderBy('name')->get(),
            'notify' => $notify === null ? true : (bool) $notify,
            'max' => ReviewLinkService::MAX_LINKS,
        ]);
    }

    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        return $this->save(null, $request, __('Review link added.'));
    }

    public function update(Request $request, Tenant $tenant, ReviewLink $link): RedirectResponse
    {
        return $this->save($link, $request, __('Review link saved.'));
    }

    public function destroy(Request $request, Tenant $tenant, ReviewLink $link): RedirectResponse
    {
        $this->links->delete($link, $request->user());

        return back()->with('status', __('Review link removed.'));
    }

    private function save(?ReviewLink $link, Request $request, string $done): RedirectResponse
    {
        try {
            $this->links->save($link, $request->only(['provider', 'label', 'url', 'branch', 'status', 'sort_order']), $request->user());
        } catch (FeedbackRejected $e) {
            return back()->withErrors([$link === null ? 'new_'.$e->reason : 'link_'.$e->reason => $e->getMessage()])->withInput();
        }

        return back()->with('status', $done);
    }
}
