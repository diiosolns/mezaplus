<div class="card">
    <form wire:submit="save" novalidate>
        <div class="card-header">
            <div>
                <h2 class="card-title">{{ __('Public contact details') }}</h2>
                <p class="card-subtitle">{{ __('Shown on the website footer and contact page, and used to receive contact and demo requests.') }}</p>
            </div>
        </div>
        <div class="card-body">
            @if (session('contact-status'))<div class="alert alert-success" role="status">{{ session('contact-status') }}</div>@endif
            <div class="mb-3">
                <label class="form-label required" for="contact-phone">{{ __('Phone number') }}</label>
                <input id="contact-phone" type="tel" wire:model="phone" class="form-control @error('phone') is-invalid @enderror" placeholder="+255752194092">
                @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="mb-3">
                <label class="form-label required" for="contact-email">{{ __('Support email') }}</label>
                <input id="contact-email" type="email" wire:model="email" class="form-control @error('email') is-invalid @enderror">
                @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>
        <div class="card-footer text-end">
            <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">{{ __('Save') }}</button>
        </div>
    </form>
</div>
