@extends('layouts.tenant')
@section('title', __('Branding'))
@section('content')
<div class="row row-cards">
    @foreach (['logo' => $profile->logo, 'cover' => $profile->cover] as $purpose => $image)
        @php($rule = $rules[$purpose])
        <div class="col-md-6">
            <div class="card">
                <div class="card-header"><h2 class="card-title">{{ $purpose === 'logo' ? __('Logo') : __('Cover image') }}</h2></div>
                <div class="card-body">
                    @if ($image)
                        <img src="{{ route('tenant.media.show', ['tenant' => $tenant, 'media' => $image]) }}" alt="{{ $image->alt_text ?? '' }}" width="{{ $image->width }}" height="{{ $image->height }}"
                             class="{{ $purpose === 'logo' ? 'avatar avatar-xl' : 'img-fluid rounded' }} mb-3" style="{{ $purpose === 'logo' ? 'object-fit: contain' : 'max-height: 180px; width: 100%; object-fit: cover' }}">
                    @else
                        <p class="text-secondary">{{ $purpose === 'logo' ? __('No logo yet.') : __('No cover image yet.') }}</p>
                    @endif
                    <form method="POST" action="{{ route('tenant.branding.image.store', ['tenant' => $tenant, 'purpose' => $purpose]) }}" enctype="multipart/form-data" novalidate>
                        @csrf
                        <label class="form-label" for="{{ $purpose }}_image">{{ $image ? __('Replace image') : __('Upload image') }}</label>
                        <input id="{{ $purpose }}_image" type="file" name="image" accept="image/jpeg,image/png,image/webp" class="form-control @error('image', $purpose) is-invalid @enderror" required>
                        @error('image', $purpose)<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <small class="form-hint">{{ __('JPEG, PNG or WebP up to :size MB, at least :w × :h pixels.', ['size' => round($maxKb / 1024, 1), 'w' => $rule['min_width'], 'h' => $rule['min_height']]) }}</small>
                        <label class="form-label mt-2" for="{{ $purpose }}_alt">{{ __('Description for screen readers (optional)') }}</label>
                        <input id="{{ $purpose }}_alt" name="alt_text" maxlength="255" class="form-control" value="{{ $image?->alt_text }}">
                        <button type="submit" class="btn btn-primary mt-3">{{ __('Upload') }}</button>
                    </form>
                    @if ($image)
                        <form method="POST" action="{{ route('tenant.branding.image.destroy', ['tenant' => $tenant, 'purpose' => $purpose]) }}" class="mt-2" onsubmit="return confirm(@js(__('Remove this image?')))">
                            @csrf @method('DELETE')
                            <button type="submit" class="btn btn-link text-danger px-0">{{ __('Remove image') }}</button>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    @endforeach
    <div class="col-12">
        <livewire:tenant.branding-editor />
    </div>
</div>
@endsection
