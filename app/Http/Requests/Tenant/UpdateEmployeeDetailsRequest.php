<?php

namespace App\Http\Requests\Tenant;

use App\DTOs\Access\EmployeeDetailsData;
use App\Models\Tenancy\TenantMembership;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEmployeeDetailsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('membership'));
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        /** @var TenantMembership $membership */
        $membership = $this->route('membership');

        return [
            'employee_number' => ['nullable', 'string', 'max:30', Rule::unique('employee_profiles', 'employee_number')
                ->where('tenant_id', (int) app(TenantContext::class)->id())
                ->ignore($membership->id, 'membership_id')],
            'job_title' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9 ]{7,20}$/'],
        ];
    }

    public function toData(): EmployeeDetailsData
    {
        return EmployeeDetailsData::fromInput($this->validated());
    }
}
