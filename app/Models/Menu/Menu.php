<?php

namespace App\Models\Menu;

use App\Enums\Tenancy\MenuStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use App\Models\Tenancy\Branch;
use Database\Factories\Menu\MenuFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * SRS §07.4 menus (tenant-owned). Phase 02 creates the onboarding draft; Phase 06 adds the
 * builder, translations, branches, schedules and publishing (ADR-0016). Status changes only
 * through MenuService.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $public_id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property MenuStatus $status
 * @property int $sort_order
 * @property Carbon|null $published_at
 * @property Carbon|null $archived_at
 */
#[Fillable(['name', 'slug', 'description', 'sort_order'])]
#[UseFactory(MenuFactory::class)]
class Menu extends Model
{
    /** @use HasFactory<MenuFactory> */
    use BelongsToTenant, HasFactory, HasPublicId;

    protected $attributes = [
        'status' => 'draft',
        'description' => null,
        'sort_order' => 0,
        'published_at' => null,
        'archived_at' => null,
    ];

    protected function casts(): array
    {
        return [
            'status' => MenuStatus::class,
            'published_at' => 'datetime',
            'archived_at' => 'datetime',
            'sort_order' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function isPublished(): bool
    {
        return $this->status === MenuStatus::Published;
    }

    /** @return HasMany<MenuTranslation, $this> */
    public function translations(): HasMany
    {
        return $this->hasMany(MenuTranslation::class);
    }

    /** @return HasMany<MenuCategory, $this> */
    public function categories(): HasMany
    {
        return $this->hasMany(MenuCategory::class)->orderBy('sort_order')->orderBy('id');
    }

    /** @return HasMany<MenuSchedule, $this> */
    public function schedules(): HasMany
    {
        return $this->hasMany(MenuSchedule::class)->orderBy('day_of_week')->orderBy('starts_at');
    }

    /** @return BelongsToMany<Branch, $this> */
    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'menu_branches');
    }
}
