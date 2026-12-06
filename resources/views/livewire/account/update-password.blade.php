<div class="card">
    <form wire:submit="save" novalidate>
        <div class="card-header"><h2 class="card-title">{{ __('Change password') }}</h2></div>
        <div class="card-body">
            @if (session('password-status'))<div class="alert alert-success" role="status">{{ session('password-status') }}</div>@endif
            <div class="mb-3">
                <label class="form-label required" for="current-password">{{ __('Current password') }}</label>
                <input id="current-password" type="password" wire:model="current_password" class="form-control @error('current_password') is-invalid @enderror" autocomplete="current-password">
                @error('current_password')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="mb-3">
                <label class="form-label required" for="new-password">{{ __('New password') }}</label>
                <input id="new-password" type="password" wire:model="password" class="form-control @error('password') is-invalid @enderror" autocomplete="new-password">
                @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <small class="form-hint">{{ __('At least 10 characters, including letters and numbers.') }}</small>
            </div>
            <div class="mb-3">
                <label class="form-label required" for="new-password-confirmation">{{ __('Confirm new password') }}</label>
                <input id="new-password-confirmation" type="password" wire:model="password_confirmation" class="form-control" autocomplete="new-password">
            </div>
        </div>
        <div class="card-footer text-end">
            <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">{{ __('Update password') }}</button>
        </div>
    </form>
</div>
