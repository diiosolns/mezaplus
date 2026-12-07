<div class="card">
    <div class="card-body border-bottom py-3">
        @include('partials.flash')
        <div class="row g-2">
            <div class="col-md-5">
                <label class="visually-hidden" for="employee-search">{{ __('Search') }}</label>
                <input id="employee-search" type="search" class="form-control" wire:model.live.debounce.400ms="search" placeholder="{{ __('Search by name, email, number or job title') }}" maxlength="100">
            </div>
            <div class="col-md-3">
                <label class="visually-hidden" for="employee-status">{{ __('Status') }}</label>
                <select id="employee-status" class="form-select" wire:model.live="status">
                    <option value="">{{ __('All statuses') }}</option>
                    @foreach ($statuses as $option)
                        <option value="{{ $option->value }}">{{ $option->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label class="visually-hidden" for="employee-branch">{{ __('Branch') }}</label>
                <select id="employee-branch" class="form-select" wire:model.live="branch">
                    <option value="">{{ __('All branches') }}</option>
                    @foreach ($branches as $option)
                        <option value="{{ $option->public_id }}">{{ $option->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-vcenter card-table">
            <thead>
                <tr>
                    <th>{{ __('Name') }}</th>
                    <th>{{ __('Roles') }}</th>
                    <th>{{ __('Branches') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th class="w-1"><span class="visually-hidden">{{ __('Actions') }}</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($employees as $employee)
                    <tr wire:key="employee-{{ $employee->public_id }}">
                        <td>
                            <a href="{{ route('tenant.employees.show', ['tenant' => $this->tenant(), 'membership' => $employee]) }}">{{ $employee->user->name }}</a>
                            @if ($employee->is_owner)<span class="badge bg-purple-lt ms-1">{{ __('Owner') }}</span>@endif
                            @if ($employee->id === $actorId)<span class="badge bg-secondary-lt ms-1">{{ __('You') }}</span>@endif
                            <div class="text-secondary small">{{ $employee->user->email }}@if ($employee->profile?->job_title) · {{ $employee->profile->job_title }}@endif</div>
                        </td>
                        <td>
                            @foreach ($employee->roles as $role)
                                <span class="badge bg-blue-lt">{{ __($role->name) }}</span>
                            @endforeach
                        </td>
                        <td class="text-secondary">
                            @if ($employee->hasAllBranches())
                                {{ __('All branches') }}
                            @elseif ($employee->branches->isEmpty())
                                <span class="text-warning">{{ __('No branch') }}</span>
                            @else
                                {{ $employee->branches->pluck('name')->join(', ') }}
                            @endif
                        </td>
                        <td><span class="badge {{ $employee->status->badgeClass() }}">{{ $employee->status->label() }}</span></td>
                        <td class="text-nowrap">
                            @can('deactivate', $employee)
                                @if ($employee->isActive())
                                    <button type="button" class="btn btn-sm btn-outline-danger" wire:click="deactivate('{{ $employee->public_id }}')" wire:confirm="{{ __('Deactivate :name? Their access is revoked immediately.', ['name' => $employee->user->name]) }}">{{ __('Deactivate') }}</button>
                                @else
                                    <button type="button" class="btn btn-sm btn-outline-success" wire:click="reactivate('{{ $employee->public_id }}')">{{ __('Reactivate') }}</button>
                                @endif
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5">
                            <div class="empty py-4">
                                <p class="empty-title">{{ __('No employees found.') }}</p>
                                <p class="empty-subtitle text-secondary">{{ __('Try a different search or filter.') }}</p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($employees->hasPages())
        <div class="card-footer">{{ $employees->links() }}</div>
    @endif
</div>
