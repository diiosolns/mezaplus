<?php

namespace App\Models\Menu;

use App\Enums\Tenancy\MenuStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use Database\Factories\Menu\MenuFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * SRS §07.4 menus (tenant-owned). Phase 02 only creates the onboarding draft; the menu
 * builder and publishing arrive in Phase 06. Status changes only through services.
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
    ];

    protected function casts(): array
    {
        return [
            'status' => MenuStatus::class,
            'published_at' => 'datetime',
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
}
