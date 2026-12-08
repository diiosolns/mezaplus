<?php

namespace App\Models\Loyalty;

use App\Enums\Loyalty\ProgramStatus;
use App\Enums\Loyalty\ProgramType;
use App\Enums\Loyalty\UnitType;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use App\Models\Tenancy\Branch;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * SRS §07.7 loyalty_programs (ADR-0020 §1–8, §15–16).
 *
 * @property int $id
 * @property string $public_id
 * @property string $name
 * @property string|null $description
 * @property ProgramType $program_type
 * @property int $earning_rate
 * @property string|null $spend_unit
 * @property string|null $min_spend
 * @property int $welcome_bonus
 * @property int $birthday_bonus
 * @property int|null $expiry_days
 * @property ProgramStatus $status
 * @property int|null $created_by
 * @property Carbon|null $activated_at
 * @property Carbon|null $paused_at
 * @property Carbon|null $archived_at
 */
class LoyaltyProgram extends Model
{
    use BelongsToTenant, HasPublicId;

    protected $guarded = ['*'];

    protected $attributes = ['status' => 'draft', 'welcome_bonus' => 0, 'birthday_bonus' => 0];

    protected $hidden = ['live_marker'];

    protected function casts(): array
    {
        return [
            'program_type' => ProgramType::class,
            'status' => ProgramStatus::class,
            'earning_rate' => 'integer',
            'spend_unit' => 'decimal:2',
            'min_spend' => 'decimal:2',
            'welcome_bonus' => 'integer',
            'birthday_bonus' => 'integer',
            'expiry_days' => 'integer',
            'activated_at' => 'datetime',
            'paused_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function unit(): UnitType
    {
        return $this->program_type->unit();
    }

    /** @return BelongsToMany<Branch, $this> */
    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'loyalty_program_branches', 'program_id', 'branch_id')->withTimestamps();
    }

    /** @return HasMany<LoyaltyReward, $this> */
    public function rewards(): HasMany
    {
        return $this->hasMany(LoyaltyReward::class, 'program_id');
    }

    /** @return HasMany<LoyaltyAccount, $this> */
    public function accounts(): HasMany
    {
        return $this->hasMany(LoyaltyAccount::class, 'program_id');
    }

    public function includesBranch(?int $branchId): bool
    {
        return $branchId !== null && $this->branches()->where('branches.id', $branchId)->exists();
    }

    /** "1 point per TZS 100" / "1 stamp per visit". */
    public function earningSummary(): string
    {
        if ($this->program_type === ProgramType::Points) {
            return __(':units per :amount spent', [
                'units' => $this->unit()->format($this->earning_rate),
                'amount' => Money::format((string) $this->spend_unit),
            ]);
        }

        return __(':units per visit', ['units' => $this->unit()->format($this->earning_rate)]);
    }
}
