<?php

namespace App\Models\Tenancy;

use App\Enums\Tenancy\MembershipStatus;
use App\Enums\Tenancy\TenantStatus;
use App\Models\Billing\TenantSubscription;
use App\Models\Concerns\HasPublicId;
use App\Models\Menu\Menu;
use App\Models\Scopes\TenantScope;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A restaurant business (SRS §07.1). The tenant itself is not tenant-scoped. Its child
 * relations are already constrained by tenant_id, so they bypass the context scope; this
 * lets the platform area read one tenant's children without setting that tenant's context.
 * The route key is the slug (/app/{tenant}); platform routes bind by public_id.
 *
 * Status is not mass assignable: it changes only through TenantStatusService.
 *
 * @property int $id
 * @property string $public_id
 * @property string $name
 * @property string $slug
 * @property string $business_type
 * @property TenantStatus $status
 * @property string $timezone
 * @property string $currency
 * @property string $locale
 * @property Carbon|null $approved_at
 * @property Carbon|null $activated_at
 * @property Carbon|null $suspended_at
 * @property Carbon|null $archived_at
 * @property Carbon $created_at
 */
#[Fillable(['name', 'slug', 'business_type', 'timezone', 'currency', 'locale'])]
#[UseFactory(TenantFactory::class)]
class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory, HasPublicId;

    protected $attributes = [
        'status' => 'pending',
        'business_type' => 'restaurant',
        'timezone' => 'Africa/Dar_es_Salaam',
        'currency' => 'TZS',
        'locale' => 'en',
        'approved_at' => null,
        'activated_at' => null,
        'suspended_at' => null,
        'archived_at' => null,
    ];

    protected function casts(): array
    {
        return [
            'status' => TenantStatus::class,
            'approved_at' => 'datetime',
            'activated_at' => 'datetime',
            'suspended_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** @return HasMany<TenantMembership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(TenantMembership::class)->withoutGlobalScope(TenantScope::class);
    }

    /** @return HasMany<TenantMembership, $this> */
    public function owners(): HasMany
    {
        return $this->memberships()->where('is_owner', true)->where('status', MembershipStatus::Active->value);
    }

    /** @return HasMany<TenantSetting, $this> */
    public function settings(): HasMany
    {
        return $this->hasMany(TenantSetting::class)->withoutGlobalScope(TenantScope::class);
    }

    /** @return HasMany<Branch, $this> */
    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class)->withoutGlobalScope(TenantScope::class);
    }

    /** @return HasMany<Menu, $this> */
    public function menus(): HasMany
    {
        return $this->hasMany(Menu::class)->withoutGlobalScope(TenantScope::class);
    }

    /** @return HasOne<TenantSubscription, $this> */
    public function subscription(): HasOne
    {
        return $this->hasOne(TenantSubscription::class)->withoutGlobalScope(TenantScope::class);
    }

    public function isActive(): bool
    {
        return $this->status === TenantStatus::Active;
    }
}
