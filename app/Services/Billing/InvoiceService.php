<?php

namespace App\Services\Billing;

use App\Enums\Billing\InvoiceStatus;
use App\Enums\Billing\InvoiceType;
use App\Enums\Billing\PaymentStatus;
use App\Exceptions\Billing\BillingRuleViolation;
use App\Models\Billing\Invoice;
use App\Models\Billing\InvoiceItem;
use App\Models\Billing\Payment;
use App\Models\Billing\SubscriptionPlan;
use App\Models\Billing\TenantSubscription;
use App\Models\Platform\PlatformSetting;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Services\Platform\PlatformSettingsService;
use App\Support\Money;
use App\Support\TenantContext;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * SRS §07.1 invoices (ADR-0014). An invoice is a snapshot: plan code/name, price, currency,
 * billing cycle, period and tax rate are copied at issue and never recomputed, so editing a
 * plan never changes history. Invoice numbers come from one global sequence row locked
 * FOR UPDATE (PREFIX-YEAR-000001). At most one open invoice per subscription (unique
 * generated column invoices_one_open_uq).
 *
 * Callers hold the subscription row lock (SubscriptionService / PaymentService).
 */
class InvoiceService
{
    public const SEQUENCE_KEY = 'billing.invoice_sequence';

    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditService $audit,
    ) {}

    /**
     * @param  list<array{description: string, amount: string}>  $adjustments  extra lines (e.g. a negative credit)
     */
    public function issue(
        TenantSubscription $subscription,
        InvoiceType $type,
        SubscriptionPlan $plan,
        string $unitPrice,
        CarbonInterface $periodStart,
        CarbonInterface $periodEnd,
        array $adjustments = [],
        ?User $actor = null,
    ): Invoice {
        return BillingTenant::run($this->context, $subscription->tenant_id, function () use ($subscription, $type, $plan, $unitPrice, $periodStart, $periodEnd, $adjustments, $actor): Invoice {
            if (Invoice::query()->where('subscription_id', $subscription->id)->where('status', InvoiceStatus::Issued->value)->exists()) {
                throw new BillingRuleViolation(__('There is already an unpaid invoice. Pay or cancel it first.'));
            }

            $lines = [[
                'description' => __(':plan plan, :start to :end', [
                    'plan' => $plan->name,
                    'start' => $periodStart->format('d M Y'),
                    'end' => $periodEnd->format('d M Y'),
                ]),
                'quantity' => 1,
                'unit_price' => $unitPrice,
                'amount' => $unitPrice,
            ]];
            foreach ($adjustments as $line) {
                $lines[] = ['description' => $line['description'], 'quantity' => 1, 'unit_price' => $line['amount'], 'amount' => $line['amount']];
            }

            $subtotal = Money::add(...array_column($lines, 'amount'));
            if (Money::compare($subtotal, '0.00') < 0) {
                $subtotal = '0.00';
            }
            $taxRate = Money::fromCents(Money::toCents((string) config('billing.tax_rate', '0')));
            $tax = Money::percentOf($subtotal, $taxRate);

            $invoice = new Invoice;
            $invoice->forceFill([
                'subscription_id' => $subscription->id,
                'invoice_number' => $this->nextNumber(),
                'type' => $type,
                'status' => InvoiceStatus::Issued,
                'plan_id' => $plan->id,
                'plan_code' => $plan->code,
                'plan_name' => $plan->name,
                'billing_cycle' => $subscription->billing_cycle,
                'period_starts_at' => $periodStart,
                'period_ends_at' => $periodEnd,
                'subtotal' => $subtotal,
                'tax_rate' => $taxRate,
                'tax' => $tax,
                'total' => Money::add($subtotal, $tax),
                'currency' => $subscription->currency,
                'issued_at' => now(),
                'due_at' => now()->addDays((int) config('billing.invoice_due_days', 7)),
                'created_by' => $actor?->id,
            ]);

            try {
                $invoice->save();
            } catch (UniqueConstraintViolationException) {
                throw new BillingRuleViolation(__('There is already an unpaid invoice. Pay or cancel it first.'));
            }

            foreach ($lines as $line) {
                (new InvoiceItem)->forceFill($line + ['invoice_id' => $invoice->id])->save();
            }

            $this->audit->record('invoice.issued', $invoice, [
                'number' => $invoice->invoice_number,
                'type' => $type->value,
                'plan' => $plan->code,
                'total' => $invoice->total,
                'currency' => $invoice->currency,
            ], tenantId: $subscription->tenant_id, actor: $actor);

            return $invoice;
        });
    }

    /** Voids an unpaid invoice (nothing paid on it); pending payment notices are rejected. */
    public function void(Invoice $invoice, string $reason, ?User $actor = null): void
    {
        BillingTenant::run($this->context, $invoice->tenant_id, function () use ($invoice, $reason, $actor): void {
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isOpen() || Money::compare((string) $locked->amount_paid, '0.00') > 0) {
                throw new BillingRuleViolation(__('Only an unpaid invoice with no payments can be cancelled.'));
            }

            $locked->forceFill(['status' => InvoiceStatus::Void, 'voided_at' => now(), 'void_reason' => $reason])->save();

            Payment::query()->where('invoice_id', $locked->id)->where('status', PaymentStatus::Pending->value)
                ->get()->each(fn (Payment $p) => $p->forceFill([
                    'status' => PaymentStatus::Rejected,
                    'rejected_at' => now(),
                    'rejection_reason' => __('The invoice was cancelled.'),
                ])->save());

            $this->audit->record('invoice.voided', $locked, ['number' => $locked->invoice_number, 'reason' => $reason], tenantId: $locked->tenant_id, actor: $actor);
        });
    }

    /** The open invoice of a subscription, if any. */
    public function openFor(TenantSubscription $subscription): ?Invoice
    {
        return Invoice::acrossTenants()->where('subscription_id', $subscription->id)
            ->where('status', InvoiceStatus::Issued->value)->first();
    }

    /** Next number from the global sequence, under a row lock (callers are in a transaction). */
    public function nextNumber(): string
    {
        $row = PlatformSetting::query()->where('setting_key', self::SEQUENCE_KEY)->lockForUpdate()->first();

        if ($row === null) {
            try {
                PlatformSetting::query()->create(['setting_key' => self::SEQUENCE_KEY, 'setting_value' => 0]);
            } catch (UniqueConstraintViolationException) {
                // Created concurrently; lock it below.
            }
            $row = PlatformSetting::query()->where('setting_key', self::SEQUENCE_KEY)->lockForUpdate()->firstOrFail();
        }

        $next = (int) $row->setting_value + 1;
        $row->forceFill(['setting_value' => $next])->save();
        DB::afterCommit(fn () => Cache::forget(PlatformSettingsService::CACHE_KEY));

        return sprintf('%s-%s-%06d', config('billing.invoice_prefix', 'MP'), now()->format('Y'), $next);
    }
}
