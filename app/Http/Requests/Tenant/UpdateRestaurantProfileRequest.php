<?php

namespace App\Http\Requests\Tenant;

use App\Http\Controllers\Tenant\RestaurantSettingsController;
use Illuminate\Foundation\Http\FormRequest;

/** Restaurant profile and contacts (settings.manage; the route checks the permission). */
class UpdateRestaurantProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('settings.manage');
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'display_name' => ['required', 'string', 'min:2', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9 ]{7,20}$/'],
            'email' => ['nullable', 'string', 'email:rfc', 'max:191'],
            'website' => ['nullable', 'string', 'max:255', 'url:https'],
            'timezone' => RestaurantSettingsController::timezoneRule(),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'phone.regex' => __('Enter a valid phone number.'),
            'website.url' => __('Enter a full https:// address.'),
        ];
    }
}
