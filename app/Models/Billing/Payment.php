<?php

namespace App\Models\Billing;

use App\Enums\Billing\PaymentMethod;
use App\Enums\Billing\PaymentStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use App\Models\Tenancy\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * SRS §07.1 payments (tenant-owned). Manual payments only (ADR-0014): a restaurant's
 * payment notice (pending) or a platform-recorded payment (confirmed). Written by
 * PaymentService only.
 *
 * @property int $id
 * @property string $public_id
 * @property int $tenant_id
 * @property int $invoice_id
 * @property string $amount
 * @property string $currency
 * @property PaymentMethod $method
 * @property string $reference
 * @property PaymentStatus $status
 * @property Carbon|null $paid_at
 * @property int|null $submitted_by
 * @property int|null $recorded_by
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $rejected_at
 * @property string|null $rejection_reason
 * @property string|null $idempotency_key
 * @property string|null $notes
 * @property-read Invoice $invoice
 * @property-read Tenant $tenant
 */
class Payment extends Model
{
    use BelongsToTenant, HasPublicId;

    protected $guarded = ['*'];

    protected $attributes = [
        'status' => 'pending',
        'paid_at' => null,
        'submitted_by' => null,
        'recorded_by' => null,
        'confirmed_at' => null,
        'rejected_at' => null,
        'rejection_reason' => null,
        'idempotency_key' => null,
        'notes' => null,
    ];

    protected function casts(): array
    {
        return [
            'method' => PaymentMethod::class,
            'status' => PaymentStatus::class,
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
