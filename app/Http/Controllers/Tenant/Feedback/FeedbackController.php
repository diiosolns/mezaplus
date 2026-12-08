<?php

namespace App\Http\Controllers\Tenant\Feedback;

use App\Enums\Feedback\FeedbackStatus;
use App\Exceptions\Feedback\FeedbackRejected;
use App\Http\Controllers\Controller;
use App\Models\Feedback\CustomerFeedback;
use App\Models\Feedback\ReviewLink;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Services\Access\TenantAccessService;
use App\Services\Feedback\FeedbackService;
use App\Services\Tenancy\TenantSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Feedback inbox (SRS §09.2 feedback.index, ADR-0021 §9–12). Reading needs feedback.view and
 * is limited to the member's branches; replying, hiding, restoring and archiving need
 * feedback.respond and are audited (FeedbackService). Opening new feedback marks it read.
 */
class FeedbackController extends Controller
{
    public function __construct(private readonly FeedbackService $feedback, private readonly TenantAccessService $access) {}

    public function index(Request $request, Tenant $tenant): View
    {
        $status = FeedbackStatus::tryFrom((string) $request->query('status'));
        $rating = filter_var($request->query('rating'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);
        $branch = is_string($request->query('branch')) ? Branch::query()->where('public_id', $request->query('branch'))->first() : null;

        $list = $this->feedback->visibleTo($request->user(), $tenant)->with(['branch', 'customer'])
            ->when($status !== null, fn ($q) => $q->where('status', $status->value), fn ($q) => $q->whereNotIn('status', [FeedbackStatus::Hidden->value, FeedbackStatus::Archived->value]))
            ->when($rating !== false && $rating !== null, fn ($q) => $q->where('rating', $rating))
            ->when($branch !== null, fn ($q) => $q->where('branch_id', $branch->id))
            ->latest('submitted_at')->latest('id')->paginate(25)->withQueryString();

        $visible = $this->feedback->visibleTo($request->user(), $tenant);

        return view('tenant.feedback.index', [
            'tenant' => $tenant,
            'feedback' => $list,
            'statuses' => FeedbackStatus::cases(),
            'branches' => $this->branchOptions($request, $tenant),
            'newCount' => (clone $visible)->where('status', FeedbackStatus::New->value)->count(),
            'average' => (clone $visible)->where('status', '<>', FeedbackStatus::Hidden->value)->where('submitted_at', '>=', now()->subDays(30))->avg('rating'),
            'canManageLinks' => $this->access->can($request->user(), 'settings.manage', $tenant),
            'linkCount' => ReviewLink::query()->count(),
        ]);
    }

    public function show(Request $request, Tenant $tenant, CustomerFeedback $feedback): View
    {
        abort_unless($this->feedback->canSee($request->user(), $tenant, $feedback), 404);
        $this->feedback->markRead($feedback);

        return view('tenant.feedback.show', [
            'tenant' => $tenant,
            'feedback' => $feedback->load(['branch', 'customer', 'hiddenBy', 'responses.user']),
            'canRespond' => $this->access->can($request->user(), 'feedback.respond', $tenant),
            'canViewCustomer' => $this->access->can($request->user(), 'customers.view', $tenant),
        ]);
    }

    public function respond(Request $request, Tenant $tenant, CustomerFeedback $feedback): RedirectResponse
    {
        return $this->act(fn () => $this->feedback->respond($tenant, $feedback, $request->user(), $request->input('response')),
            $feedback->wants_reply ? __('Reply saved. The customer will also get it by e-mail.') : __('Reply saved.'), 'response');
    }

    public function hide(Request $request, Tenant $tenant, CustomerFeedback $feedback): RedirectResponse
    {
        return $this->act(fn () => $this->feedback->hide($tenant, $feedback, $request->user(), $request->input('reason')), __('Feedback hidden as spam.'));
    }

    public function restore(Request $request, Tenant $tenant, CustomerFeedback $feedback): RedirectResponse
    {
        return $this->act(fn () => $this->feedback->restore($tenant, $feedback, $request->user()), __('Feedback restored.'));
    }

    public function archive(Request $request, Tenant $tenant, CustomerFeedback $feedback): RedirectResponse
    {
        return $this->act(fn () => $this->feedback->archive($tenant, $feedback, $request->user()), __('Feedback archived.'));
    }

    /** Feedback e-mails to staff on or off (settings.manage). */
    public function settings(Request $request, Tenant $tenant, TenantSettingsService $settings): RedirectResponse
    {
        abort_unless($this->access->can($request->user(), 'settings.manage', $tenant), 403);
        $settings->set(FeedbackService::SETTING_NOTIFY, $request->boolean('notify'));

        return back()->with('status', __('Settings saved.'));
    }

    private function act(\Closure $action, string $done, string $field = 'feedback'): RedirectResponse
    {
        try {
            $action();
        } catch (FeedbackRejected $e) {
            if ($e->reason === 'forbidden') {
                abort(403);
            }

            return back()->withErrors([$field => $e->getMessage()])->withInput();
        }

        return back()->with('status', $done);
    }

    /** @return Collection<int, Branch> */
    private function branchOptions(Request $request, Tenant $tenant)
    {
        $membership = $this->access->membershipFor($request->user(), $tenant);
        $ids = $membership === null ? [] : $this->access->branchIds($membership);

        return Branch::query()->when($ids !== null, fn ($q) => $q->whereIn('id', $ids ?: [0]))->orderBy('name')->get();
    }
}
