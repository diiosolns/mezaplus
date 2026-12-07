{{-- Roles and branches. Only roles/branches within the current member's authority are offered;
     the server enforces the same rule (AccessAuthority). Expects: $assignableRoles,
     $assignableBranches, $canAssignAllBranches, $selectedRoles, $selectedScope, $selectedBranches. --}}
<fieldset class="mb-3">
    <legend class="form-label required">{{ __('Roles') }}</legend>
    <div class="row">
        @forelse ($assignableRoles as $role)
            <div class="col-md-6">
                <label class="form-check">
                    <input class="form-check-input" type="checkbox" name="roles[]" value="{{ $role->public_id }}" @checked(in_array($role->public_id, $selectedRoles, true))>
                    <span class="form-check-label">{{ __($role->name) }}
                        @unless ($role->is_system)<span class="badge bg-azure-lt ms-1">{{ __('Custom') }}</span>@endunless
                    </span>
                </label>
            </div>
        @empty
            <p class="text-secondary">{{ __('You cannot assign any roles.') }}</p>
        @endforelse
    </div>
    @error('roles')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
    @error('roles.*')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
</fieldset>
<fieldset class="mb-3" x-data="{ scope: @js($selectedScope) }">
    <legend class="form-label required">{{ __('Branch access') }}</legend>
    @if ($canAssignAllBranches)
        <label class="form-check">
            <input class="form-check-input" type="radio" name="branch_scope" value="all" x-model="scope">
            <span class="form-check-label">{{ __('All branches, including future ones') }}</span>
        </label>
    @endif
    <label class="form-check">
        <input class="form-check-input" type="radio" name="branch_scope" value="selected" x-model="scope">
        <span class="form-check-label">{{ __('Only selected branches') }}</span>
    </label>
    <div class="ms-4 mt-2" x-show="scope === 'selected'">
        @forelse ($assignableBranches as $branch)
            <label class="form-check">
                <input class="form-check-input" type="checkbox" name="branches[]" value="{{ $branch->public_id }}" @checked(in_array($branch->public_id, $selectedBranches, true))>
                <span class="form-check-label">{{ $branch->name }}@if ($branch->is_primary) <span class="text-secondary small">({{ __('primary') }})</span>@endif</span>
            </label>
        @empty
            <p class="text-secondary">{{ __('No branches available.') }}</p>
        @endforelse
        <small class="form-hint">{{ __('With no branch selected the employee cannot act in any branch.') }}</small>
    </div>
    @error('branch_scope')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
    @error('branches.*')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
</fieldset>
