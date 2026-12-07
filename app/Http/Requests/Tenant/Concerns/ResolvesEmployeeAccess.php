<?php

namespace App\Http\Requests\Tenant\Concerns;

use App\DTOs\Access\EmployeeAccessData;
use App\Enums\Access\BranchScope;
use App\Models\Access\Role;
use App\Models\Tenancy\Branch;
use App\Support\TenantContext;
use Illuminate\Validation\Rule;

/**
 * Role and branch inputs are public ids (`roles[]`, `branches[]`), resolved inside the
 * tenant in context; unknown or foreign ids fail validation. Authority over the chosen
 * roles/branches is enforced by the service (AccessAuthority), not here.
 */
trait ResolvesEmployeeAccess
{
    /** @return array<string, list<mixed>> */
    protected function accessRules(): array
    {
        $tenantId = (int) app(TenantContext::class)->id();

        return [
            'roles' => ['required', 'array', 'min:1', 'max:20'],
            'roles.*' => ['string', 'size:26', 'distinct', function (string $attribute, mixed $value, \Closure $fail) use ($tenantId): void {
                $ok = Role::query()->forTenant($tenantId)->where('public_id', (string) $value)->exists();
                if (! $ok) {
                    $fail(__('The selected role is invalid.'));
                }
            }],
            'branch_scope' => ['required', Rule::enum(BranchScope::class)],
            'branches' => ['nullable', 'array', 'max:200'],
            'branches.*' => ['string', 'size:26', 'distinct', Rule::exists('branches', 'public_id')->where('tenant_id', $tenantId)],
        ];
    }

    public function toAccess(): EmployeeAccessData
    {
        $tenantId = (int) app(TenantContext::class)->id();
        $scope = BranchScope::from((string) $this->validated('branch_scope'));

        $roleIds = Role::query()->forTenant($tenantId)->whereIn('public_id', (array) $this->validated('roles'))->pluck('id')->map(fn ($id) => (int) $id)->all();
        $branchIds = $scope === BranchScope::All ? [] : Branch::query()->whereIn('public_id', (array) ($this->validated('branches') ?? []))->pluck('id')->map(fn ($id) => (int) $id)->all();

        return new EmployeeAccessData(array_values($roleIds), $scope, array_values($branchIds));
    }
}
