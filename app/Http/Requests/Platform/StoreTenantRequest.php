<?php

namespace App\Http\Requests\Platform;

use App\DTOs\Tenancy\TenantRegistrationData;
use App\Enums\Tenancy\RegistrationSource;
use App\Models\User;
use App\Support\Locales;
use App\Support\Tenancy\TenantSlug;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Platform creates a restaurant for an owner. An existing account becomes the owner;
 * a new email gets an account and a "set your password" link (ADR-0012).
 */
class StoreTenantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('platform.tenants.create');
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'slug' => TenantSlug::normalise((string) $this->input('slug')),
            'owner_email' => strtolower(trim((string) $this->input('owner_email'))),
        ]);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'restaurant_name' => ['required', 'string', 'min:2', 'max:150'],
            'slug' => TenantSlug::rules(),
            'business_type' => ['required', Rule::in((array) config('tenancy.business_types'))],
            'locale' => ['required', Rule::in(Locales::codes())],
            'plan' => ['nullable', 'string', Rule::exists('subscription_plans', 'code')->where('status', 'active')],
            'subscription_start' => ['nullable', Rule::in(['trial', 'paid'])],
            'owner_email' => ['required', 'string', 'email', 'max:191'],
            'owner_name' => [Rule::requiredIf(fn () => ! $this->ownerExists()), 'nullable', 'string', 'max:120'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'slug.regex' => __('Use lowercase letters, numbers and single hyphens only.'),
            'slug.not_in' => __('This address is reserved. Please choose another.'),
            'slug.unique' => __('This address is already taken. Please choose another.'),
            'owner_name.required' => __('Enter the owner\'s name to create their account.'),
        ];
    }

    public function toData(): TenantRegistrationData
    {
        $owner = User::query()->where('email', $this->validated('owner_email'))->first();

        return TenantRegistrationData::fromInput($this->validated(), RegistrationSource::Platform, $owner);
    }

    private function ownerExists(): bool
    {
        return User::query()->where('email', (string) $this->input('owner_email'))->exists();
    }
}
