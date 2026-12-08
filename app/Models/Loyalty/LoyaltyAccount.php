<?php

namespace App\Models\Loyalty;

use App\Enums\Loyalty\AccountStatus;
use App\Enums\Loyalty\UnitType;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use App\Models\Customer\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * SRS §07.7 loyalty_accounts: one per restaurant, customer and programme (ADR-0020 §3). The
 * balances are a summary kept in the same transaction as each ledger entry; they are never
 * edited directly.
 *
 * @property int $id
 * @property string $public_id
 * @property int $customer_id
 * @property int $program_id
 * @property string $membership_number
 * @property int $points_balance
 * @property int $stamps_balance
 * @property AccountStatus $status
 * @property Carbon $enrolled_at
 * @property Carbon|null $welcome_bonus_at
 * @property int|null $birthday_bonus_year
 * @property Carbon|null $last_activity_at
 * @property Carbon|null $closed_at
 */
class LoyaltyAccount extends Model
{
    use BelongsToTenant, HasPublicId;

    protected $guarded = ['*'];

    protected $attributes = ['status' => 'active', 'points_balance' => 0, 'stamps_balance' => 0];

    protected function casts(): array
    {
        return [
            'status' => AccountStatus::class,
            'points_balance' => 'integer',
            'stamps_balance' => 'integer',
            'birthday_bonus_year' => 'integer',
            'enrolled_at' => 'datetime',
            'welcome_bonus_at' => 'datetime',
            'last_activity_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function balance(UnitType $unit): int
    {
        return (int) $this->getAttribute($unit->balanceColumn());
    }

    /** 1234 5678 */
    public function displayNumber(): string
    {
        return substr($this->membership_number, 0, 4).' '.substr($this->membership_number, 4);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<LoyaltyProgram, $this> */
    public function program(): BelongsTo
    {
        return $this->belongsTo(LoyaltyProgram::class, 'program_id');
    }

    /** @return HasMany<LoyaltyTransaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(LoyaltyTransaction::class, 'account_id');
    }

    /** @return HasMany<LoyaltyPointLot, $this> */
    public function lots(): HasMany
    {
        return $this->hasMany(LoyaltyPointLot::class, 'account_id');
    }

    /** @return HasMany<LoyaltyRewardClaim, $this> */
    public function claims(): HasMany
    {
        return $this->hasMany(LoyaltyRewardClaim::class, 'account_id');
    }
}
