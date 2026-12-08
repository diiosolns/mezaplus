<?php

namespace App\Models\Campaign;

use App\Enums\Campaign\CampaignAudience;
use App\Enums\Campaign\CampaignStatus;
use App\Enums\Campaign\OfferType;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use App\Models\Media\MediaAsset;
use App\Models\Menu\MenuCategory;
use App\Models\Menu\MenuItem;
use App\Models\Tenancy\Branch;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * SRS §07.6 campaigns (ADR-0018). Changes go through CampaignService; campaigns are never
 * deleted (ended, then archived), because vouchers and redemptions refer to them.
 *
 * @property int $id
 * @property string $public_id
 * @property string $name internal name
 * @property string $title shown to customers
 * @property string|null $description
 * @property string|null $terms
 * @property int|null $banner_id
 * @property OfferType $offer_type
 * @property CampaignAudience $audience
 * @property int $priority
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property CampaignStatus $status
 * @property bool $is_stackable
 * @property int $voucher_validity_minutes
 * @property Carbon|null $published_at
 * @property Carbon|null $paused_at
 * @property Carbon|null $ended_at
 * @property Carbon|null $archived_at
 */
class Campaign extends Model
{
    use BelongsToTenant, HasPublicId;

    protected $attributes = [
        'status' => 'draft',
        'audience' => 'anyone',
        'priority' => 0,
        'is_stackable' => false,
        'voucher_validity_minutes' => 1440,
        'description' => null,
        'terms' => null,
    ];

    protected function casts(): array
    {
        return [
            'offer_type' => OfferType::class,
            'audience' => CampaignAudience::class,
            'status' => CampaignStatus::class,
            'priority' => 'integer',
            'is_stackable' => 'boolean',
            'voucher_validity_minutes' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'published_at' => 'datetime',
            'paused_at' => 'datetime',
            'ended_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /**
     * Inside its dates and published (scheduled or active, not paused). Weekday/hour windows
     * are checked by CampaignEligibilityService.
     */
    public function isRunningAt(CarbonInterface $at): bool
    {
        return in_array($this->status, [CampaignStatus::Scheduled, CampaignStatus::Active], true)
            && ($this->starts_at === null || $this->starts_at->lte($at))
            && ($this->ends_at === null || $this->ends_at->gt($at));
    }

    /** @return HasOne<CampaignReward, $this> */
    public function reward(): HasOne
    {
        return $this->hasOne(CampaignReward::class);
    }

    /** @return HasMany<CampaignRule, $this> */
    public function rules(): HasMany
    {
        return $this->hasMany(CampaignRule::class);
    }

    /** @return HasOne<CampaignLimit, $this> */
    public function limits(): HasOne
    {
        return $this->hasOne(CampaignLimit::class);
    }

    /** @return HasMany<CampaignSchedule, $this> */
    public function schedules(): HasMany
    {
        return $this->hasMany(CampaignSchedule::class)->orderBy('day_of_week')->orderBy('starts_at');
    }

    /** @return BelongsToMany<Branch, $this> */
    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'campaign_branches')->withTimestamps();
    }

    /** @return BelongsToMany<MenuItem, $this> */
    public function menuItems(): BelongsToMany
    {
        return $this->belongsToMany(MenuItem::class, 'campaign_menu_items')->withTimestamps();
    }

    /** @return BelongsToMany<MenuCategory, $this> */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(MenuCategory::class, 'campaign_categories', 'campaign_id', 'category_id')->withTimestamps();
    }

    /** @return BelongsTo<MediaAsset, $this> */
    public function banner(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'banner_id');
    }

    /** @return HasMany<Coupon, $this> */
    public function coupons(): HasMany
    {
        return $this->hasMany(Coupon::class);
    }

    public function rule(string $type): ?string
    {
        $rules = $this->relationLoaded('rules') ? $this->rules : $this->rules()->get();

        return $rules->first(fn (CampaignRule $r): bool => $r->rule_type->value === $type)?->rule_value;
    }
}
