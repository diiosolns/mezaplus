<?php

namespace App\Models\Loyalty;

use App\Enums\Loyalty\TransactionType;
use App\Enums\Loyalty\UnitType;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use App\Models\Tenancy\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * SRS §07.7 loyalty_transactions: the immutable signed ledger (ADR-0020). Rows are only ever
 * inserted by LoyaltyLedgerService; updating or deleting one throws.
 *
 * @property int $id
 * @property string $public_id
 * @property int $account_id
 * @property int|null $branch_id
 * @property TransactionType $transaction_type
 * @property UnitType $unit_type
 * @property int $amount
 * @property int $balance_after
 * @property string $source_type
 * @property int|null $source_id
 * @property int|null $reverses_id
 * @property string $idempotency_key
 * @property string|null $reason
 * @property int|null $created_by
 * @property Carbon $occurred_at
 */
class LoyaltyTransaction extends Model
{
    use BelongsToTenant, HasPublicId;

    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected $hidden = ['idempotency_key'];

    public const SOURCE_VISIT = 'customer_visit';

    public const SOURCE_CLAIM = 'reward_claim';

    public const SOURCE_ADJUSTMENT = 'adjustment';

    public const SOURCE_LOT = 'point_lot';

    public const SOURCE_ACCOUNT = 'account';

    public const SOURCE_TRANSACTION = 'transaction';

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Loyalty transactions are immutable.'));
        static::deleting(fn () => throw new LogicException('Loyalty transactions are immutable.'));
    }

    protected function casts(): array
    {
        return [
            'transaction_type' => TransactionType::class,
            'unit_type' => UnitType::class,
            'amount' => 'integer',
            'balance_after' => 'integer',
            'occurred_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<LoyaltyAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(LoyaltyAccount::class, 'account_id');
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<LoyaltyPointAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(LoyaltyPointAllocation::class, 'transaction_id');
    }
}
