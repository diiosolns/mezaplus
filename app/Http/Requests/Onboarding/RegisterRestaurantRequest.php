<?php

namespace App\Http\Requests\Onboarding;

use App\DTOs\Tenancy\TenantRegistrationData;
use App\Enums\Tenancy\RegistrationSource;
use App\Models\User;
use App\Support\Tenancy\TenantSlug;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Self-service restaurant registration (SRS §03). Guests also create their owner account;
 * signed-in users add another restaurant to their existing account.
 */
class RegisterRestaurantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) config('tenancy.registration.enabled');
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
        $rules = [
            'restaurant_name' => ['required', 'string', 'min:2', 'max:150'],
            'slug' => TenantSlug::rules(),
            'business_type' => ['required', Rule::in((array) config('tenancy.business_types'))],
            'plan' => ['nullable', 'string', Rule::exists('subscription_plans', 'code')->where('status', 'active')->where('is_public', true)],
            'accept_terms' => ['accepted'],
            // Honeypot: real people leave it empty.
            'website' => ['nullable', 'max:0'],
        ];

        if ($this->user() === null) {
            $rules += [
                'owner_name' => ['required', 'string', 'max:120'],
                'owner_email' => ['required', 'string', 'email', 'max:191', Rule::unique('users', 'email')],
                'owner_phone' => ['nullable', 'string', 'regex:/^\+?[0-9 ]{9,20}$/'],
                'password' => ['required', 'confirmed', Password::defaults()],
            ];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'slug.regex' => __('Use lowercase letters, numbers and single hyphens only.'),
            'slug.not_in' => __('This address is reserved. Please choose another.'),
            'slug.unique' => __('This address is already taken. Please choose another.'),
            'owner_email.unique' => __('An account with this email already exists. Sign in first, then add your restaurant.'),
            'accept_terms.accepted' => __('Please confirm that you are authorised to register this business.'),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'restaurant_name' => __('restaurant name'),
            'slug' => __('restaurant address'),
            'owner_name' => __('your name'),
            'owner_email' => __('email address'),
            'owner_phone' => __('phone number'),
            'business_type' => __('business type'),
            'plan' => __('plan'),
        ];
    }

    public function toData(): TenantRegistrationData
    {
        /** @var User|null $user */
        $user = $this->user();
        $input = $this->validated();
        $input['locale'] = app()->getLocale();
        $input['owner_phone'] = isset($input['owner_phone']) ? preg_replace('/\s+/', '', (string) $input['owner_phone']) : null;

        return TenantRegistrationData::fromInput($input, RegistrationSource::SelfService, $user);
    }
}
