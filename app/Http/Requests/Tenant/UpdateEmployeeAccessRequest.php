<?php

namespace App\Http\Requests\Tenant;

use App\Http\Requests\Tenant\Concerns\ResolvesEmployeeAccess;
use Illuminate\Foundation\Http\FormRequest;

class UpdateEmployeeAccessRequest extends FormRequest
{
    use ResolvesEmployeeAccess;

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('membership'));
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return $this->accessRules();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['roles.required' => __('Choose at least one role.')];
    }
}
