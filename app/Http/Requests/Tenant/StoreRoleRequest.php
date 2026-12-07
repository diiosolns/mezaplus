<?php

namespace App\Http\Requests\Tenant;

use App\Models\Access\Role;
use App\Support\Access\PermissionCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create or update a custom role (permissions must also be within the actor's own — service). */
class StoreRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $role = $this->route('role');

        return $role instanceof Role
            ? $this->user()->can('update', $role)
            : $this->user()->can('create', Role::class);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => ['string', 'distinct', Rule::in(PermissionCatalog::assignableTenantPermissions())],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['permissions.required' => __('Choose at least one permission.')];
    }
}
