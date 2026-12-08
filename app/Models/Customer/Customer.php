<?php

namespace App\Models\Customer;

use App\Enums\Customer\ConsentType;
use App\Enums\Customer\CustomerStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use App\Support\Customer\ContactMask;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * SRS §07.7 customers (ADR-0019 §4–8): one verified person at one restaurant. Phone and email
 * are encrypted (the *_ciphertext columns, cast "encrypted") and found through their HMAC blind
 * index (*_hash). None of these columns is ever serialised; staff screens show them masked
 * unless the member may manage customers.
 *
 * @property int $id
 * @property string $public_id
 * @property string|null $name
 * @property string|null $phone_hash
 * @property string|null $phone_ciphertext decrypted phone number (E.164)
 * @property string|null $email_hash
 * @property string|null $email_ciphertext decrypted email address
 * @property Carbon|null $phone_verified_at
 * @property Carbon|null $email_verified_at
 * @property int|null $birth_month
 * @property int|null $birth_day
 * @property Carbon|null $birthday_set_at
 * @property CustomerStatus $status
 * @property string|null $visit_code_hash
 * @property Carbon|null $visit_code_expires_at
 * @property Carbon $registered_at
 * @property Carbon|null $last_seen_at
 * @property Carbon|null $erased_at
 */
class Customer extends Model
{
    use BelongsToTenant, HasPublicId;

    protected $attributes = ['status' => 'active'];

    protected $hidden = ['phone_hash', 'phone_ciphertext', 'email_hash', 'email_ciphertext', 'visit_code_hash'];

    protected function casts(): array
    {
        return [
            'phone_ciphertext' => 'encrypted',
            'email_ciphertext' => 'encrypted',
            'phone_verified_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'birthday_set_at' => 'datetime',
            'status' => CustomerStatus::class,
            'visit_code_expires_at' => 'datetime',
            'registered_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'erased_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function phone(): ?string
    {
        return $this->phone_ciphertext;
    }

    public function email(): ?string
    {
        return $this->email_ciphertext;
    }

    public function maskedPhone(): ?string
    {
        return $this->phone_ciphertext !== null ? ContactMask::phone($this->phone_ciphertext) : null;
    }

    public function maskedEmail(): ?string
    {
        return $this->email_ciphertext !== null ? ContactMask::email($this->email_ciphertext) : null;
    }

    /** A short label for staff lists: the name, else the masked contact. */
    public function displayName(): string
    {
        if ($this->status === CustomerStatus::Erased) {
            return __('Erased customer');
        }

        return $this->name ?? $this->maskedPhone() ?? $this->maskedEmail() ?? __('Customer');
    }

    public function isActive(): bool
    {
        return $this->status === CustomerStatus::Active;
    }

    public function hasBirthday(): bool
    {
        return $this->birth_month !== null && $this->birth_day !== null;
    }

    /** @return HasMany<CustomerConsent, $this> */
    public function consents(): HasMany
    {
        return $this->hasMany(CustomerConsent::class);
    }

    /** @return HasMany<CustomerVisit, $this> */
    public function visits(): HasMany
    {
        return $this->hasMany(CustomerVisit::class);
    }

    public function hasActiveConsent(ConsentType $type): bool
    {
        return $this->consents()->where('consent_type', $type->value)->whereNull('revoked_at')->exists();
    }
}
