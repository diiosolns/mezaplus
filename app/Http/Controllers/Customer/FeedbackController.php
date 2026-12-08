<?php

namespace App\Http\Controllers\Customer;

use App\Enums\Qr\QrCodeType;
use App\Enums\Tenancy\BranchStatus;
use App\Exceptions\Feedback\FeedbackRejected;
use App\Http\Controllers\Customer\Concerns\PortalForms;
use App\Http\Middleware\ResolveCustomerSession;
use App\Models\Qr\QrCode;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Services\Feedback\FeedbackService;
use App\Services\Feedback\ReviewLinkService;
use App\Services\Qr\PublicPortal;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Feedback on the portal (SRS §09.3, ADR-0021 §9–12):
 *
 * - GET  /r/{restaurant}/feedback: rating 1–5, optional comment and branch; signed-in
 *   customers with a verified e-mail may ask for a reply by e-mail. The feedback QR code
 *   opens this page.
 * - POST /r/{restaurant}/feedback: signed single-use form token, same-site Origin, rate
 *   limited per IP; one feedback per visitor or customer, branch and day.
 * - GET  /r/{restaurant}/feedback/thanks: thank you, and the restaurant's review links for
 *   everyone, whatever the rating (no review gating, no reward).
 *
 * Feedback is private to the restaurant and works on every plan, also while a restricted
 * subscription hides the menu. Pages are never cached or indexed.
 */
class FeedbackController extends PortalController
{
    use PortalForms;

    public const PURPOSE = 'feedback';

    public function create(Request $request, string $restaurant): Response
    {
        return $this->private($this->page($request, $restaurant, function (Tenant $tenant, ?Branch $branch, string $locale) use ($request): Response {
            return $this->formPage($request, $tenant, $branch, $locale, null, 200, null, []);
        }, whileHidden: true));
    }

    public function store(Request $request, string $restaurant): Response
    {
        return $this->private($this->page($request, $restaurant, function (Tenant $tenant, ?Branch $branch, string $locale) use ($request): Response {
            $old = $request->only(['rating', 'comment', 'branch', 'wants_reply']);
            if (($refused = $this->refuse($request, $tenant, self::PURPOSE)) !== null) {
                return $refused === 419
                    ? $this->formPage($request, $tenant, $branch, $locale, __('This page was open too long or was already used. Please try again.'), 419, null, $old)
                    : $this->unavailable($refused, $tenant);
            }
            $chosen = $this->chosenBranch($request->input('branch'));
            if ($chosen === false) {
                return $this->formPage($request, $tenant, $branch, $locale, __('Choose a branch of this restaurant.'), 422, 'branch', $old);
            }
            $qr = $this->qr($tenant, $request->input('qr'));
            $customer = ResolveCustomerSession::customer($request);
            try {
                $feedback = app(FeedbackService::class)->submit($tenant, $chosen, $customer, $this->tracking->currentVisitorId($tenant, $request), $qr,
                    $request->input('rating'), $request->input('comment'), $request->boolean('wants_reply'), $locale);
            } catch (FeedbackRejected $e) {
                if ($e->reason === 'duplicate') {
                    return $this->toThanks($tenant, $chosen, 'duplicate');
                }

                return $this->formPage($request, $tenant, $branch, $locale, $e->getMessage(), 422, $e->reason, $old);
            }

            return $this->toThanks($tenant, $chosen ?? $branch);
        }, whileHidden: true));
    }

    public function thanks(Request $request, string $restaurant): Response
    {
        return $this->private($this->page($request, $restaurant, function (Tenant $tenant, ?Branch $branch, string $locale) use ($request): Response {
            return $this->view('customer.feedback-thanks', $tenant, $branch, $locale, [
                'links' => app(ReviewLinkService::class)->forPortal($branch),
                'duplicate' => $request->query('done') === 'duplicate',
                'signedIn' => ResolveCustomerSession::customer($request),
            ]);
        }, whileHidden: true));
    }

    /** @param array<string, mixed> $old */
    private function formPage(Request $request, Tenant $tenant, ?Branch $branch, string $locale, ?string $error, int $status, ?string $field, array $old): Response
    {
        $customer = ResolveCustomerSession::customer($request);
        $qr = is_string($request->input('qr', $request->query('qr'))) && preg_match('/^[0-9A-Za-z]{1,64}$/', (string) $request->input('qr', $request->query('qr'))) === 1
            ? (string) $request->input('qr', $request->query('qr')) : null;

        return $this->form($request, $tenant, 'customer.feedback', $branch, $locale, [
            'branches' => Branch::query()->where('status', BranchStatus::Active->value)->orderByDesc('is_primary')->orderBy('name')->get(),
            'token' => $this->token($tenant, self::PURPOSE),
            'canAskReply' => $customer !== null && $customer->email_verified_at !== null && $customer->email() !== null,
            'customer' => $customer,
            'qr' => $qr,
            'old' => $old,
            'maxComment' => FeedbackService::MAX_COMMENT,
        ], $error, $status, $field);
    }

    /** The chosen branch: null for "not sure / whole restaurant", false when unknown. */
    private function chosenBranch(mixed $slug): Branch|false|null
    {
        if (! is_string($slug) || $slug === '') {
            return null;
        }
        if (preg_match('/^[a-z0-9-]{1,60}$/', $slug) !== 1) {
            return false;
        }

        return Branch::query()->where('status', BranchStatus::Active->value)->where('slug', $slug)->first() ?? false;
    }

    private function qr(Tenant $tenant, mixed $token): ?QrCode
    {
        if (! is_string($token) || preg_match('/^[0-9A-Za-z]{1,64}$/', $token) !== 1) {
            return null;
        }

        return QrCode::query()->where('public_token', $token)->where('type', QrCodeType::Feedback->value)->first();
    }

    private function toThanks(Tenant $tenant, ?Branch $branch, ?string $done = null): Response
    {
        return redirect()->to(route('customer.feedback.thanks', ['restaurant' => $tenant->slug] + ($done !== null ? ['done' => $done] : []) + PublicPortal::query($branch)), 303);
    }
}
