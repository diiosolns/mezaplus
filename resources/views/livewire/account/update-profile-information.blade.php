<div class="card">
    <form wire:submit="save" novalidate>
        <div class="card-header"><h2 class="card-title">{{ __('Profile information') }}</h2></div>
        <div class="card-body">
            @if (session('profile-status'))<div class="alert alert-success" role="status">{{ session('profile-status') }}</div>@endif
            <div class="mb-3">
                <label class="form-label required" for="profile-name">{{ __('Full name') }}</label>
                <input id="profile-name" type="text" wire:model="name" class="form-control @error('name') is-invalid @enderror" autocomplete="name">
                @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="mb-3">
                <label class="form-label required" for="profile-email">{{ __('Email address') }}</label>
                <input id="profile-email" type="email" wire:model="email" class="form-control @error('email') is-invalid @enderror" autocomplete="email">
                @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <small class="form-hint">{{ __('Changing your email requires verifying the new address.') }}</small>
            </div>
            <div class="mb-3">
                <label class="form-label" for="profile-phone">{{ __('Phone number') }}</label>
                <input id="profile-phone" type="tel" wire:model="phone" class="form-control @error('phone') is-invalid @enderror" placeholder="+255 7XX XXX XXX" autocomplete="tel">
                @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>
        <div class="card-footer text-end">
            <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">{{ __('Save') }}</button>
        </div>
    </form>
</div>
