<?php

namespace App\Http\Requests\Platform;

use App\Enums\Tenancy\TenantStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateTenantStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('platform.tenants.status');
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(TenantStatus::class)->except([TenantStatus::Pending])],
            'reason' => [Rule::requiredIf(fn () => in_array($this->input('status'), ['suspended', 'archived'], true)), 'nullable', 'string', 'max:500'],
        ];
    }

    public function targetStatus(): TenantStatus
    {
        return TenantStatus::from((string) $this->validated('status'));
    }
}
