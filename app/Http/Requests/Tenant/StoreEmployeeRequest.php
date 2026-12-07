<?php

namespace App\Http\Requests\Tenant;

use App\DTOs\Access\EmployeeData;
use App\Http\Requests\Tenant\Concerns\ResolvesEmployeeAccess;
use App\Models\Tenancy\TenantMembership;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Invite (default) or directly add an employee (ADR-0013 decisions 5 and 6). */
class StoreEmployeeRequest extends FormRequest
{
    use ResolvesEmployeeAccess;

    public function authorize(): bool
    {
        return $this->user()->can('create', TenantMembership::class);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['email' => strtolower(trim((string) $this->input('email')))]);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $tenantId = (int) app(TenantContext::class)->id();

        return [
            'method' => ['required', Rule::in(['invite', 'add'])],
            'email' => ['required', 'string', 'email', 'max:191'],
            'name' => [Rule::requiredIf(fn () => $this->input('method') === 'add' && ! $this->accountExists()), 'nullable', 'string', 'min:2', 'max:120'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9 ]{7,20}$/'],
            'job_title' => ['nullable', 'string', 'max:100'],
            'employee_number' => ['nullable', 'string', 'max:30', Rule::unique('employee_profiles', 'employee_number')->where('tenant_id', $tenantId)],
            ...$this->accessRules(),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => __('Enter the person\'s name to create their account.'),
            'roles.required' => __('Choose at least one role.'),
            'phone.regex' => __('Enter a valid phone number.'),
        ];
    }

    public function toData(): EmployeeData
    {
        return new EmployeeData(
            email: (string) $this->validated('email'),
            name: EmployeeData::clean($this->validated('name')),
            phone: EmployeeData::clean($this->validated('phone')),
            jobTitle: EmployeeData::clean($this->validated('job_title')),
            employeeNumber: EmployeeData::clean($this->validated('employee_number')),
            access: $this->toAccess(),
        );
    }

    private function accountExists(): bool
    {
        return User::query()->where('email', (string) $this->input('email'))->exists();
    }
}
