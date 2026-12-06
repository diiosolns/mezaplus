<?php

namespace App\Models\Access;

use App\Enums\Access\PermissionScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * SRS §07.2 permissions: the catalogue of module.action codes (seeded from
 * App\Support\Access\PermissionCatalog).
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $module
 * @property PermissionScope $scope
 */
#[Fillable(['code', 'name', 'module', 'scope'])]
class Permission extends Model
{
    protected function casts(): array
    {
        return ['scope' => PermissionScope::class];
    }

    /** @return BelongsToMany<Role, $this> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_permissions')->withTimestamps();
    }
}
