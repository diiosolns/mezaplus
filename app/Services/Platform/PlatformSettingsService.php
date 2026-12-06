<?php

namespace App\Services\Platform;

use App\DTOs\Platform\ContactDetails;
use App\Models\Platform\PlatformSetting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Reads and writes platform-wide settings (SRS §07.1 platform_settings).
 *
 * Settings are cached as one map under a platform-scoped key (never tenant data).
 * Writes invalidate the cache only after the transaction commits.
 */
class PlatformSettingsService
{
    public const CACHE_KEY = 'platform:settings:v1';

    public const CONTACT_PHONE = 'contact.phone';

    public const CONTACT_EMAIL = 'contact.email';

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->all();

        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn (): array => PlatformSetting::query()
            ->pluck('setting_value', 'setting_key')
            ->all());
    }

    public function set(string $key, mixed $value, ?User $actor = null): void
    {
        $this->setMany([$key => $value], $actor);
    }

    /** @param  array<string, mixed>  $values */
    public function setMany(array $values, ?User $actor = null): void
    {
        DB::transaction(function () use ($values, $actor): void {
            foreach ($values as $key => $value) {
                PlatformSetting::query()->updateOrCreate(
                    ['setting_key' => $key],
                    ['setting_value' => $value, 'updated_by' => $actor?->id],
                );
            }

            DB::afterCommit(fn () => Cache::forget(self::CACHE_KEY));
        });
    }

    /** Insert a default only when the key does not exist yet (idempotent seeding). */
    public function seedDefault(string $key, mixed $value): bool
    {
        $created = PlatformSetting::query()->firstOrCreate(
            ['setting_key' => $key],
            ['setting_value' => $value],
        )->wasRecentlyCreated;

        if ($created) {
            Cache::forget(self::CACHE_KEY);
        }

        return $created;
    }

    public function contactDetails(): ContactDetails
    {
        return new ContactDetails(
            phone: (string) $this->get(self::CONTACT_PHONE, config('mezaplus.contact_defaults.phone')),
            email: (string) $this->get(self::CONTACT_EMAIL, config('mezaplus.contact_defaults.email')),
        );
    }

    public function updateContactDetails(ContactDetails $details, ?User $actor = null): void
    {
        $this->setMany([
            self::CONTACT_PHONE => $details->phone,
            self::CONTACT_EMAIL => $details->email,
        ], $actor);
    }

    /**
     * Validation rules shared by the platform settings screen and the console command.
     *
     * @return array<string, list<string>>
     */
    public static function contactRules(): array
    {
        return [
            'phone' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9][0-9 ]{6,18}$/'],
            'email' => ['required', 'string', 'email:rfc', 'max:191'],
        ];
    }

    /** Normalise a phone number to +<digits>. */
    public static function normalisePhone(string $phone): string
    {
        return '+'.(preg_replace('/\D+/', '', $phone) ?? '');
    }
}
