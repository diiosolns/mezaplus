<?php

namespace App\Http\Controllers\Platform;

use App\Enums\Billing\InvoiceStatus;
use App\Enums\Billing\PaymentMethod;
use App\Enums\Billing\PaymentStatus;
use App\Enums\Billing\SubscriptionStatus;
use App\Exceptions\Billing\BillingRuleViolation;
use App\Exceptions\Billing\DuplicatePaymentReference;
use App\Exceptions\Billing\InvoiceNotPayable;
use App\Http\Controllers\Controller;
use App\Models\Billing\Invoice;
use App\Models\Billing\Payment;
use App\Models\Billing\SubscriptionPlan;
use App\Models\Billing\TenantSubscription;
use App\Services\Billing\InvoiceService;
use App\Services\Billing\PaymentService;
use App\Services\Billing\SubscriptionService;
use App\Services\Platform\PlatformSettingsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * SRS §09.1 platform.subscriptions.*, platform.invoices.*, platform.payments.* (ADR-0014).
 * Viewing needs platform.billing.view; every change needs platform.billing.manage
 * (Owner/Administrator). Billing rows are tenant-owned, so they are read across tenants
 * explicitly and written through the billing services, which set the tenant context.
 */
class BillingController extends Controller
{
    public function __construct(private readonly SubscriptionService $subscriptions) {}

    // ---------------------------------------------------------------- subscriptions

    public function subscriptions(Request $request): View
    {
        Gate::authorize('platform.billing.view');
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(SubscriptionStatus::class)],
            'plan' => ['nullable', 'string', 'max:50'],
        ]);

        $query = TenantSubscription::acrossTenants()->with(['tenant', 'plan', 'pendingPlan'])
            ->when($filters['status'] ?? null, fn (Builder $q, string $s) => $q->where('status', $s))
            ->when($filters['plan'] ?? null, fn (Builder $q, string $p) => $q->whereHas('plan', fn ($w) => $w->where('code', $p)))
            ->when(trim((string) ($filters['q'] ?? '')) !== '', function (Builder $q) use ($filters): void {
                $like = '%'.addcslashes(trim($filters['q']), '%_\\').'%';
                $q->whereHas('tenant', fn ($t) => $t->where('name', 'like', $like)->orWhere('slug', 'like', $like));
            })
            ->orderBy('ends_at');

        return view('platform.billing.subscriptions', [
            'subscriptions' => $query->paginate(25)->withQueryString(),
            'statuses' => SubscriptionStatus::cases(),
            'plans' => SubscriptionPlan::query()->orderBy('sort_order')->get(),
            'filters' => $filters,
            'pendingPayments' => Payment::acrossTenants()->where('status', PaymentStatus::Pending->value)->count(),
        ]);
    }

    public function subscription(TenantSubscription $billingSubscription): View
    {
        Gate::authorize('platform.billing.view');
        $subscription = $billingSubscription->load(['tenant', 'plan', 'pendingPlan']);

        return view('platform.billing.subscription', [
            'subscription' => $subscription,
            'status' => $this->subscriptions->effectiveStatus($subscription),
            'invoices' => Invoice::acrossTenants()->where('subscription_id', $subscription->id)->latest('issued_at')->latest('id')->get(),
            'plans' => SubscriptionPlan::query()->available()->get(),
            'canManage' => Gate::allows('platform.billing.manage'),
        ]);
    }

    public function changePlan(Request $request, TenantSubscription $billingSubscription): RedirectResponse
    {
        Gate::authorize('platform.billing.manage');
        $code = $request->validate(['plan' => ['required', 'string', 'max:50']])['plan'];
        $plan = SubscriptionPlan::query()->available()->where('code', $code)->first()
            ?? throw ValidationException::withMessages(['plan' => __('This plan is not available.')]);

        $this->guard(fn () => $this->subscriptions->platformChangePlan($billingSubscription, $plan, $request->user()));

        return back()->with('status', __('Plan changed to :plan.', ['plan' => $plan->name]));
    }

    public function extend(Request $request, TenantSubscription $billingSubscription): RedirectResponse
    {
        Gate::authorize('platform.billing.manage');
        $days = (int) $request->validate(['days' => ['required', 'integer', 'min:1', 'max:365']])['days'];

        $this->guard(fn () => $this->subscriptions->extend($billingSubscription, $days, $request->user()));

        return back()->with('status', __('Subscription extended by :days days.', ['days' => $days]));
    }

    public function issueRenewal(Request $request, TenantSubscription $billingSubscription): RedirectResponse
    {
        Gate::authorize('platform.billing.manage');
        $invoice = $this->guard(fn () => $this->subscriptions->renew($billingSubscription->tenant, $request->user()));

        return redirect()->route('platform.invoices.show', ['billingInvoice' => $invoice->public_id])->with('status', __('Invoice ready.'));
    }

    // ---------------------------------------------------------------- invoices

    public function invoices(Request $request): View
    {
        Gate::authorize('platform.billing.view');
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(InvoiceStatus::class)],
        ]);

        $query = Invoice::acrossTenants()->with('tenant')
            ->when($filters['status'] ?? null, fn (Builder $q, string $s) => $q->where('status', $s))
            ->when(trim((string) ($filters['q'] ?? '')) !== '', function (Builder $q) use ($filters): void {
                $like = '%'.addcslashes(trim($filters['q']), '%_\\').'%';
                $q->where(fn ($w) => $w->where('invoice_number', 'like', $like)
                    ->orWhereHas('tenant', fn ($t) => $t->where('name', 'like', $like)->orWhere('slug', 'like', $like)));
            })
            ->latest('issued_at')->latest('id');

        return view('platform.billing.invoices', [
            'invoices' => $query->paginate(25)->withQueryString(),
            'statuses' => InvoiceStatus::cases(),
            'filters' => $filters,
        ]);
    }

    public function invoice(Invoice $billingInvoice): View
    {
        Gate::authorize('platform.billing.view');

        return view('platform.billing.invoice', [
            'invoice' => $billingInvoice->load(['tenant', 'items' => fn ($q) => $q->withoutGlobalScopes(), 'payments' => fn ($q) => $q->withoutGlobalScopes()]),
            'methods' => PaymentMethod::cases(),
            'idempotencyKey' => (string) Str::ulid(),
            'canManage' => Gate::allows('platform.billing.manage'),
        ]);
    }

    public function recordPayment(Request $request, Invoice $billingInvoice, PaymentService $payments): RedirectResponse
    {
        Gate::authorize('platform.billing.manage');
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999', 'decimal:0,2'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'reference' => ['required', 'string', 'min:3', 'max:100'],
            'paid_at' => ['nullable', 'date', 'before_or_equal:now'],
            'notes' => ['nullable', 'string', 'max:255'],
            'idempotency_key' => ['required', 'string', 'ulid'],
        ]);

        try {
            $payments->record($billingInvoice, [
                'amount' => (string) $data['amount'],
                'method' => $data['method'],
                'reference' => $data['reference'],
                'paid_at' => isset($data['paid_at']) ? now()->parse($data['paid_at']) : now(),
                'notes' => $data['notes'] ?? null,
            ], $request->user(), $data['idempotency_key']);
        } catch (DuplicatePaymentReference $e) {
            throw ValidationException::withMessages(['reference' => $e->getMessage()]);
        } catch (BillingRuleViolation|InvoiceNotPayable $e) {
            throw ValidationException::withMessages(['amount' => $e->getMessage()]);
        }

        return redirect()->route('platform.invoices.show', ['billingInvoice' => $billingInvoice->public_id])->with('status', __('Payment recorded.'));
    }

    public function voidInvoice(Request $request, Invoice $billingInvoice, InvoiceService $invoices): RedirectResponse
    {
        Gate::authorize('platform.billing.manage');
        $reason = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']])['reason'];

        $this->guard(fn () => $invoices->void($billingInvoice, $reason, $request->user()));

        return back()->with('status', __('Invoice cancelled.'));
    }

    // ---------------------------------------------------------------- payments

    public function payments(Request $request): View
    {
        Gate::authorize('platform.billing.view');
        $status = $request->validate(['status' => ['nullable', Rule::enum(PaymentStatus::class)]])['status'] ?? PaymentStatus::Pending->value;

        return view('platform.billing.payments', [
            'payments' => Payment::acrossTenants()->with(['tenant', 'invoice' => fn ($q) => $q->withoutGlobalScopes(), 'submitter'])
                ->where('status', $status)->latest('id')->paginate(25)->withQueryString(),
            'statuses' => PaymentStatus::cases(),
            'status' => $status,
            'canManage' => Gate::allows('platform.billing.manage'),
        ]);
    }

    public function confirmPayment(Request $request, Payment $billingPayment, PaymentService $payments): RedirectResponse
    {
        Gate::authorize('platform.billing.manage');
        $this->guard(fn () => $payments->confirm($billingPayment, $request->user()));

        return back()->with('status', __('Payment confirmed.'));
    }

    public function rejectPayment(Request $request, Payment $billingPayment, PaymentService $payments): RedirectResponse
    {
        Gate::authorize('platform.billing.manage');
        $reason = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']])['reason'];
        $this->guard(fn () => $payments->reject($billingPayment, $reason, $request->user()));

        return back()->with('status', __('Payment rejected.'));
    }

    // ---------------------------------------------------------------- settings

    public function updateInstructions(Request $request, PlatformSettingsService $settings): RedirectResponse
    {
        Gate::authorize('platform.settings.manage');
        $text = (string) ($request->validate(['payment_instructions' => ['nullable', 'string', 'max:2000']])['payment_instructions'] ?? '');

        $settings->set('billing.payment_instructions', trim($text), $request->user());

        return back()->with('status', __('Payment instructions saved.'));
    }

    /**
     * @template T
     *
     * @param  callable(): T  $action
     * @return T
     */
    private function guard(callable $action): mixed
    {
        try {
            return $action();
        } catch (BillingRuleViolation|InvoiceNotPayable $e) {
            throw ValidationException::withMessages(['billing' => $e->getMessage()]);
        }
    }
}
