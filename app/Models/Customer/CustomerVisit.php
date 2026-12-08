<?php

namespace App\Models\Customer;

use App\Enums\Customer\CustomerVisitStatus;
use App\Enums\Customer\VisitSource;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use App\Models\Tenancy\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * SRS §07.7 customer_visits (ADR-0019 §11): a purchase confirmed by a staff member with the
 * receipt. Scans and page views are never visits.
 *
 * @property int $id
 * @property string $public_id
 * @property int $customer_id
 * @property int $branch_id
 * @property int|null $verified_by
 * @property string $receipt_reference
 * @property string $receipt_key
 * @property string $purchase_amount
 * @property VisitSource $source
 * @property int|null $coupon_redemption_id
 * @property string $idempotency_key
 * @property CustomerVisitStatus $status
 * @property Carbon $visited_at
 * @property Carbon|null $reversed_at
 * @property int|null $reversed_by
 * @property string|null $reversal_reason
 */
class CustomerVisit extends Model
{
    use BelongsToTenant, HasPublicId;

    protected $guarded = ['*'];

    protected $attributes = ['status' => 'recorded'];

    protected $hidden = ['idempotency_key', 'receipt_key', 'active_receipt_key'];

    protected function casts(): array
    {
        return [
            'purchase_amount' => 'decimal:2',
            'source' => VisitSource::class,
            'status' => CustomerVisitStatus::class,
            'visited_at' => 'datetime',
            'reversed_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<User, $this> */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
