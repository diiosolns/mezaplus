<?php

namespace App\Models\Billing;

use App\Enums\Billing\BillingCycle;
use App\Enums\Billing\InvoiceStatus;
use App\Enums\Billing\InvoiceType;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use App\Models\Tenancy\Tenant;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * SRS §07.1 invoices (tenant-owned). A snapshot of what was billed: plan, price, currency,
 * period and tax rate never change after issue (ADR-0014). Written by InvoiceService only.
 *
 * @property int $id
 * @property string $public_id
 * @property int $tenant_id
 * @property int $subscription_id
 * @property string $invoice_number
 * @property InvoiceType $type
 * @property InvoiceStatus $status
 * @property int|null $plan_id
 * @property string|null $plan_code
 * @property string|null $plan_name
 * @property BillingCycle|null $billing_cycle
 * @property Carbon|null $period_starts_at
 * @property Carbon|null $period_ends_at
 * @property string $subtotal
 * @property string $tax_rate
 * @property string $tax
 * @property string $total
 * @property string $amount_paid
 * @property string $currency
 * @property Carbon|null $issued_at
 * @property Carbon|null $due_at
 * @property Carbon|null $paid_at
 * @property Carbon|null $voided_at
 * @property string|null $void_reason
 * @property int|null $created_by
 * @property-read TenantSubscription $subscription
 * @property-read Tenant $tenant
 */
class Invoice extends Model
{
    use BelongsToTenant, HasPublicId;

    protected $guarded = ['*'];

    protected $attributes = [
        'status' => 'issued',
        'plan_id' => null,
        'plan_code' => null,
        'plan_name' => null,
        'billing_cycle' => null,
        'period_starts_at' => null,
        'period_ends_at' => null,
        'tax_rate' => '0.00',
        'tax' => '0.00',
        'amount_paid' => '0.00',
        'paid_at' => null,
        'voided_at' => null,
        'void_reason' => null,
        'created_by' => null,
    ];

    protected function casts(): array
    {
        return [
            'type' => InvoiceType::class,
            'status' => InvoiceStatus::class,
            'billing_cycle' => BillingCycle::class,
            'subtotal' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'tax' => 'decimal:2',
            'total' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'period_starts_at' => 'datetime',
            'period_ends_at' => 'datetime',
            'issued_at' => 'datetime',
            'due_at' => 'datetime',
            'paid_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /** @return BelongsTo<TenantSubscription, $this> */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(TenantSubscription::class, 'subscription_id');
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return HasMany<InvoiceItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function isOpen(): bool
    {
        return $this->status === InvoiceStatus::Issued;
    }

    /** Outstanding amount as a DECIMAL string. */
    public function balance(): string
    {
        return Money::subtract((string) $this->total, (string) $this->amount_paid);
    }
}
