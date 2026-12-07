<?php

namespace App\Services\Billing;

use App\Enums\Billing\InvoiceStatus;
use App\Enums\Billing\PaymentMethod;
use App\Enums\Billing\PaymentStatus;
use App\Exceptions\Billing\BillingRuleViolation;
use App\Exceptions\Billing\DuplicatePaymentReference;
use App\Exceptions\Billing\InvoiceNotPayable;
use App\Models\Billing\Invoice;
use App\Models\Billing\Payment;
use App\Models\Billing\TenantSubscription;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Support\Money;
use App\Support\TenantContext;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * SRS §07.1 payments, manual only (ADR-0014): no gateway, nothing is ever marked paid
 * automatically. A restaurant submits a payment notice (pending); a platform Owner/Admin
 * confirms it or records a payment directly. Confirmed amounts add to the invoice; at a zero
 * balance the invoice is paid and SubscriptionService restores/extends access at once.
 *
 * Duplicates: the reference is unique per method among non-rejected payments (generated
 * column payments_reference_uq); a form's idempotency key returns the earlier payment
 * instead of creating a second one. Lock order: subscription row, then invoice row.
 */
class PaymentService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditService $audit,
        private readonly SubscriptionService $subscriptions,
    ) {}

    /** @param  array{amount: string, method: PaymentMethod|string, reference: string, paid_at?: ?CarbonInterface, notes?: ?string}  $data */
    public function submitNotice(Invoice $invoice, array $data, User $actor, ?string $idempotencyKey = null): Payment
    {
        return $this->create($invoice, $data, $actor, $idempotencyKey, confirmed: false);
    }

    /** Platform records a payment it has already verified (confirmed at once). */
    public function record(Invoice $invoice, array $data, User $actor, ?string $idempotencyKey = null): Payment
    {
        return $this->create($invoice, $data, $actor, $idempotencyKey, confirmed: true);
    }

    public function confirm(Payment $payment, User $actor): Payment
    {
        return BillingTenant::run($this->context, $payment->tenant_id, function () use ($payment, $actor): Payment {
            [$invoice] = $this->lockInvoice($payment->invoice_id);
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== PaymentStatus::Pending) {
                throw new BillingRuleViolation(__('This payment has already been processed.'));
            }
            $this->assertPayable($invoice, (string) $locked->amount);

            $locked->forceFill(['status' => PaymentStatus::Confirmed, 'confirmed_at' => now(), 'recorded_by' => $actor->id])->save();
            $this->audit->record('payment.confirmed', $locked, $this->auditData($locked, $invoice), tenantId: $locked->tenant_id, actor: $actor);
            $this->apply($invoice, $locked, $actor);

            return $locked;
        });
    }

    public function reject(Payment $payment, string $reason, User $actor): Payment
    {
        return BillingTenant::run($this->context, $payment->tenant_id, function () use ($payment, $reason, $actor): Payment {
            [$invoice] = $this->lockInvoice($payment->invoice_id);
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== PaymentStatus::Pending) {
                throw new BillingRuleViolation(__('This payment has already been processed.'));
            }

            $locked->forceFill(['status' => PaymentStatus::Rejected, 'rejected_at' => now(), 'rejection_reason' => $reason, 'recorded_by' => $actor->id])->save();
            $this->audit->record('payment.rejected', $locked, $this->auditData($locked, $invoice) + ['reason' => $reason], tenantId: $locked->tenant_id, actor: $actor);

            return $locked;
        });
    }

    /** Upper-case, trimmed, single-spaced: "ab 12  x" and "AB 12 X" are the same reference. */
    public static function normalizeReference(string $reference): string
    {
        return mb_strtoupper((string) preg_replace('/\s+/u', ' ', trim($reference)));
    }

    private function create(Invoice $invoice, array $data, User $actor, ?string $idempotencyKey, bool $confirmed): Payment
    {
        if ($idempotencyKey !== null && ($existing = $this->byKey($idempotencyKey, $invoice)) !== null) {
            return $existing;
        }

        $method = $data['method'] instanceof PaymentMethod ? $data['method'] : PaymentMethod::from($data['method']);
        $reference = self::normalizeReference($data['reference']);
        $amount = Money::fromCents(Money::toCents((string) $data['amount']));

        if ($reference === '' || Money::compare($amount, '0.00') <= 0) {
            throw new BillingRuleViolation(__('Enter the amount and the payment reference.'));
        }

        try {
            return BillingTenant::run($this->context, $invoice->tenant_id, function () use ($invoice, $data, $actor, $idempotencyKey, $confirmed, $method, $reference, $amount): Payment {
                [$locked] = $this->lockInvoice($invoice->id);

                if ($idempotencyKey !== null && ($existing = $this->byKey($idempotencyKey, $locked)) !== null) {
                    return $existing;
                }
                $this->assertPayable($locked, $amount);
                if ($this->referenceTaken($method, $reference)) {
                    throw new DuplicatePaymentReference;
                }

                $payment = new Payment;
                $payment->forceFill([
                    'invoice_id' => $locked->id,
                    'amount' => $amount,
                    'currency' => $locked->currency,
                    'method' => $method,
                    'reference' => $reference,
                    'status' => $confirmed ? PaymentStatus::Confirmed : PaymentStatus::Pending,
                    'paid_at' => $data['paid_at'] ?? null,
                    'notes' => isset($data['notes']) && $data['notes'] !== '' ? $data['notes'] : null,
                    'submitted_by' => $confirmed ? null : $actor->id,
                    'recorded_by' => $confirmed ? $actor->id : null,
                    'confirmed_at' => $confirmed ? now() : null,
                    'idempotency_key' => $idempotencyKey,
                ])->save();

                $this->audit->record($confirmed ? 'payment.recorded' : 'payment.submitted', $payment, $this->auditData($payment, $locked), tenantId: $locked->tenant_id, actor: $actor);

                if ($confirmed) {
                    $this->apply($locked, $payment, $actor);
                }

                return $payment;
            });
        } catch (UniqueConstraintViolationException $e) {
            // A concurrent request won the race: same form (idempotency key) or same reference.
            if ($idempotencyKey !== null && ($existing = $this->byKey($idempotencyKey, $invoice)) !== null) {
                return $existing;
            }

            throw new DuplicatePaymentReference;
        }
    }

    /** Adds a confirmed payment; at zero balance the invoice is paid and access applied. */
    private function apply(Invoice $invoice, Payment $payment, User $actor): void
    {
        $invoice->amount_paid = Money::add((string) $invoice->amount_paid, (string) $payment->amount);

        if (Money::compare($invoice->balance(), '0.00') > 0) {
            $invoice->save();

            return;
        }

        $invoice->forceFill(['status' => InvoiceStatus::Paid, 'paid_at' => now()])->save();
        $this->audit->record('invoice.paid', $invoice, ['number' => $invoice->invoice_number, 'total' => $invoice->total, 'currency' => $invoice->currency], tenantId: $invoice->tenant_id, actor: $actor);
        $this->subscriptions->applyPaidInvoice($invoice, $actor);
    }

    /**
     * Locks the subscription then the invoice (the global billing lock order).
     *
     * @return array{0: Invoice, 1: TenantSubscription}
     */
    private function lockInvoice(int $invoiceId): array
    {
        $subscriptionId = Invoice::query()->whereKey($invoiceId)->value('subscription_id');
        $subscription = TenantSubscription::query()->whereKey($subscriptionId)->lockForUpdate()->firstOrFail();
        $invoice = Invoice::query()->whereKey($invoiceId)->lockForUpdate()->firstOrFail();

        return [$invoice, $subscription];
    }

    private function assertPayable(Invoice $invoice, string $amount): void
    {
        if (! $invoice->isOpen()) {
            throw new InvoiceNotPayable;
        }

        if (Money::compare($amount, $invoice->balance()) > 0) {
            throw new BillingRuleViolation(__('The amount is more than the balance of :balance :currency.', [
                'balance' => number_format((float) $invoice->balance(), 2),
                'currency' => $invoice->currency,
            ]));
        }
    }

    private function referenceTaken(PaymentMethod $method, string $reference): bool
    {
        return Payment::acrossTenants()
            ->where('method', $method->value)
            ->where('reference', $reference)
            ->where('status', '!=', PaymentStatus::Rejected->value)
            ->exists();
    }

    private function byKey(string $key, Invoice $invoice): ?Payment
    {
        $payment = Payment::acrossTenants()->where('idempotency_key', $key)->first();

        if ($payment !== null && $payment->invoice_id !== $invoice->id) {
            throw new BillingRuleViolation(__('This form was already used. Reload the page and try again.'));
        }

        return $payment;
    }

    private function auditData(Payment $payment, Invoice $invoice): array
    {
        return [
            'invoice' => $invoice->invoice_number,
            'amount' => $payment->amount,
            'currency' => $payment->currency,
            'method' => $payment->method->value,
            'reference' => $payment->reference,
        ];
    }
}
