<div class="card">
    <div class="card-body">
        @if ($sent)
            <div class="alert alert-success mb-0" role="status">
                <h3 class="alert-title">{{ __('Thank you!') }}</h3>
                <div>{{ __('We received your message and will get back to you soon.') }}</div>
            </div>
        @else
            <form wire:submit="submit" novalidate>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label required" for="inq-name">{{ __('Your name') }}</label>
                        <input id="inq-name" type="text" wire:model="name" class="form-control @error('name') is-invalid @enderror" autocomplete="name">
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label required" for="inq-email">{{ __('Email address') }}</label>
                        <input id="inq-email" type="email" wire:model="email" class="form-control @error('email') is-invalid @enderror" autocomplete="email">
                        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label @if ($type === 'demo') required @endif" for="inq-phone">{{ __('Phone number') }}</label>
                        <input id="inq-phone" type="tel" wire:model="phone" class="form-control @error('phone') is-invalid @enderror" placeholder="+255 7XX XXX XXX" autocomplete="tel">
                        @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label @if ($type === 'demo') required @endif" for="inq-business">{{ __('Restaurant / business name') }}</label>
                        <input id="inq-business" type="text" wire:model="business_name" class="form-control @error('business_name') is-invalid @enderror" autocomplete="organization">
                        @error('business_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <label class="form-label required" for="inq-message">{{ $type === 'demo' ? __('Tell us about your restaurant') : __('Message') }}</label>
                        <textarea id="inq-message" rows="4" wire:model="message" class="form-control @error('message') is-invalid @enderror"></textarea>
                        @error('message')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mp-honeypot" aria-hidden="true">
                        <label for="inq-website">Website</label>
                        <input id="inq-website" type="text" wire:model="website" tabindex="-1" autocomplete="off">
                    </div>
                    <div class="col-12">
                        <p class="text-secondary small">{{ __('We use these details only to respond to your request.') }}</p>
                        <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">{{ $type === 'demo' ? __('Request a demo') : __('Send message') }}</button>
                    </div>
                </div>
            </form>
        @endif
    </div>
</div>
