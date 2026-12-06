<?php

namespace App\Models;

use App\Enums\ThemePreference;
use App\Enums\UserStatus;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

/**
 * Global identity (SRS §07.2). A user is not tenant-owned: tenant access comes from
 * memberships (Phase 02/03), platform access from the platform gate (ADR-0005).
 *
 * @property int $id
 * @property string $public_id
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property UserStatus $status
 * @property string|null $locale
 * @property ThemePreference|null $theme
 */
#[Fillable(['name', 'email', 'phone', 'password', 'locale', 'theme'])]
#[Hidden(['password', 'remember_token'])]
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
}
