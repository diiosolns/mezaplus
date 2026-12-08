<?php

namespace App\Models;

use App\Enums\Tenancy\MembershipStatus;
use App\Enums\ThemePreference;
use App\Enums\UserStatus;
use App\Models\Access\Role;
use App\Models\Scopes\TenantScope;
use App\Models\Tenancy\TenantMembership;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Global identity (SRS §07.2). A user is not tenant-owned: restaurant access comes from
 * tenant memberships (TenantAccessService), platform access from platform roles
 * (PlatformAccessService, ADR-0010). Neither implies the other.
 *
 * @property int $id
 * @property string $public_id
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property UserStatus $status
 * @property string|null $locale
 * @property ThemePreference|null $theme
 * @property string|null $two_factor_secret
 * @property list<string>|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property int|null $two_factor_last_step
 */
#[Fillable(['name', 'email', 'phone', 'password', 'locale', 'theme'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_last_step'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** Defaults mirror the column defaults so new (unrefreshed) models are complete. */
    protected $attributes = [
        'status' => 'active',
        'phone' => null,
        'locale' => null,
        'theme' => null,
        'phone_verified_at' => null,
        'last_login_at' => null,
        'two_factor_secret' => null,
        'two_factor_recovery_codes' => null,
        'two_factor_confirmed_at' => null,
        'two_factor_last_step' => null,
    ];

    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            $user->public_id ??= (string) Str::ulid();
        });
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'status' => UserStatus::class,
            'theme' => ThemePreference::class,
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_last_step' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function isActive(): bool
    {
        return $this->status->canAuthenticate();
    }

    public function preferredLocale(): ?string
    {
        return $this->locale;
    }

    /**
     * All of this user's memberships across restaurants. The relation is constrained by
     * user_id, so it deliberately bypasses the tenant context scope (membership switching).
     *
     * @return HasMany<TenantMembership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(TenantMembership::class)->withoutGlobalScope(TenantScope::class);
    }

    /** @return HasMany<TenantMembership, $this> */
    public function activeMemberships(): HasMany
    {
        return $this->memberships()->where('status', MembershipStatus::Active->value);
    }

    /** @return BelongsToMany<Role, $this> */
    public function platformRoles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'platform_user_roles')
            ->withPivot('granted_by')
            ->withTimestamps();
    }
}
