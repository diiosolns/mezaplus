<?php

namespace App\Http\Controllers\Tenant;

use App\DTOs\Billing\PlanChangeResult;
use App\Enums\Billing\InvoiceStatus;
use App\Enums\Billing\PaymentMethod;
use App\Exceptions\Billing\BillingRuleViolation;
use App\Exceptions\Billing\DuplicatePaymentReference;
use App\Exceptions\Billing\InvoiceNotPayable;
use App\Http\Controllers\Controller;
use App\Models\Billing\Invoice;
use App\Models\Billing\SubscriptionPlan;
use App\Models\Tenancy\Tenant;
use App\Services\Billing\FeatureAccessService;
use App\Services\Billing\PaymentService;
use App\Services\Billing\SubscriptionService;
use App\Services\Platform\PlatformSettingsService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * SRS §09.2 tenant.subscription.* (ADR-0014): current plan and status, usage against the
 * plan limits, plan choice, cancellation, invoices and payment notices. Reachable while
 * restricted. Viewing and payment notices need subscription.view; changing the plan,
 * renewing and cancelling need subscription.manage (owner only).
 */
class SubscriptionController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly SubscriptionService $subscriptions,
        private readonly FeatureAccessService $features,
    ) {}

    public function show(Request $request, PlatformSettingsService $settings): View
    {
        $tenant = $this->context->tenantOrFail();
        $subscription = $this->subscriptions->current($tenant);
        $plans = SubscriptionPlan::query()->available()->where('is_public', true)->with(['prices', 'planFeatures.feature'])->orderBy('sort_order')->get();

        // Downgrade warnings: which current usage would exceed each plan's limits.
        $overLimits = [];
        foreach ($plans as $plan) {
            $overLimits[$plan->id] = array_filter($this->features->summary($tenant, $this->features->limitsOf($plan->id)), fn (array $row) => $row['over']);
        }

        return view('tenant.subscription.show', [
            'tenant' => $tenant,
            'subscription' => $subscription,
            'status' => $this->subscriptions->effectiveStatus($subscription),
            'plans' => $plans,
            // Usage against the subscribed plan (shown even while restricted).
            'usage' => $subscription !== null
                ? $this->features->summary($tenant, $this->features->limitsOf($this->subscriptions->effectivePlan($subscription)->id))
                : [],
            'overLimits' => $overLimits,
            'invoices' => Invoice::query()->latest('issued_at')->latest('id')->limit(24)->get(),
            'openInvoice' => Invoice::query()->where('status', InvoiceStatus::Issued->value)->first(),
            'canManage' => Gate::allows('subscription.manage'),
            'paymentInstructions' => (string) $settings->get('billing.payment_instructions', ''),
        ]);
    }

    public function renew(Request $request): RedirectResponse
    {
        $invoice = $this->guard(fn () => $this->subscriptions->renew($this->context->tenantOrFail(), $request->user()));

        return redirect()->route('tenant.subscription.invoice', ['tenant' => $this->context->tenantOrFail(), 'invoice' => $invoice])
            ->with('status', __('Pay this invoice to renew. Access is extended as soon as the payment is confirmed.'));
    }

    public function changePlan(Request $request): RedirectResponse
    {
        $code = $request->validate(['plan' => ['required', 'string', 'max:50']])['plan'];
        $plan = SubscriptionPlan::query()->available()->where('is_public', true)->where('code', $code)->first()
            ?? throw ValidationException::withMessages(['plan' => __('This plan is not available.')]);

        $result = $this->guard(fn () => $this->subscriptions->changePlan($this->context->tenantOrFail(), $plan, $request->user()));

        $message = match ($result->outcome) {
            PlanChangeResult::SWITCHED => __('Your plan is now :plan.', ['plan' => $plan->name]),
            PlanChangeResult::INVOICED => __('An invoice for the :plan plan was issued. The plan changes as soon as it is paid.', ['plan' => $plan->name]),
            PlanChangeResult::SCHEDULED => __('Your plan changes to :plan at the end of the current period.', ['plan' => $plan->name]),
            default => __('The scheduled plan change was cancelled.'),
        };

        if ($result->invoice !== null) {
            return redirect()->route('tenant.subscription.invoice', ['tenant' => $this->context->tenantOrFail(), 'invoice' => $result->invoice])->with('status', $message);
        }

        return back()->with('status', $message);
    }

    public function cancel(Request $request): RedirectResponse
    {
        $tenant = $this->context->tenantOrFail();
        $request->validate(['confirm_slug' => ['required', 'string', Rule::in([$tenant->slug])]], [
            'confirm_slug.in' => __('Type the restaurant address exactly to confirm.'),
        ]);

        $this->guard(fn () => $this->subscriptions->cancel($tenant, $request->user()));

        return back()->with('status', __('Your subscription will end at the end of the current period. You can undo this until then.'));
    }

    public function resume(Request $request): RedirectResponse
    {
        $this->guard(fn () => $this->subscriptions->resume($this->context->tenantOrFail(), $request->user()));

        return back()->with('status', __('Your subscription will continue.'));
    }

    public function invoice(Request $request, Tenant $tenant, Invoice $invoice, PlatformSettingsService $settings): View
    {
        $invoice->load(['items', 'payments']);

        return view('tenant.subscription.invoice', [
            'tenant' => $this->context->tenantOrFail(),
            'invoice' => $invoice,
            'methods' => PaymentMethod::cases(),
            'paymentInstructions' => (string) $settings->get('billing.payment_instructions', ''),
            'idempotencyKey' => (string) Str::ulid(),
        ]);
    }

    public function submitPayment(Request $request, Tenant $tenant, Invoice $invoice, PaymentService $payments): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999', 'decimal:0,2'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'reference' => ['required', 'string', 'min:3', 'max:100'],
            'paid_at' => ['nullable', 'date', 'before_or_equal:now', 'after:-1 year'],
            'notes' => ['nullable', 'string', 'max:255'],
            'idempotency_key' => ['required', 'string', 'ulid'],
        ]);

        try {
            $payments->submitNotice($invoice, [
                'amount' => (string) $data['amount'],
                'method' => $data['method'],
                'reference' => $data['reference'],
                'paid_at' => isset($data['paid_at']) ? now()->parse($data['paid_at']) : null,
                'notes' => $data['notes'] ?? null,
            ], $request->user(), $data['idempotency_key']);
        } catch (DuplicatePaymentReference $e) {
            throw ValidationException::withMessages(['reference' => $e->getMessage()]);
        } catch (BillingRuleViolation|InvoiceNotPayable $e) {
            throw ValidationException::withMessages(['amount' => $e->getMessage()]);
        }

        return redirect()->route('tenant.subscription.invoice', ['tenant' => $tenant, 'invoice' => $invoice])
            ->with('status', __('Thank you. MezaPlus will confirm your payment shortly.'));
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
        } catch (BillingRuleViolation $e) {
            throw ValidationException::withMessages(['subscription' => $e->getMessage()]);
        }
    }
}
