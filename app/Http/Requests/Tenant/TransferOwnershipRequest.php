<?php

namespace App\Http\Requests\Tenant;

use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;

/** Explicit confirmation: the owner's password and the restaurant's address typed out. */
class TransferOwnershipRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('transferOwnershipTo', $this->route('membership'));
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $slug = (string) app(TenantContext::class)->tenantOrFail('ownership transfer')->slug;

        return [
            'password' => ['required', 'string', 'max:255'],
            'confirm_slug' => ['required', 'string', 'in:'.$slug],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['confirm_slug.in' => __('Type the restaurant address exactly to confirm.')];
    }
}
