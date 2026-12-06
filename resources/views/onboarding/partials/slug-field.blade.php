{{-- Restaurant address (slug). Expects an Alpine scope with `slug` and `touched`. --}}
<div class="mb-3">
    <label class="form-label required" for="slug">{{ __('Restaurant address') }}</label>
    <div class="input-group @error('slug') is-invalid @enderror">
        <span class="input-group-text">{{ rtrim(preg_replace('#^https?://#', '', url('/r')), '/') }}/</span>
        <input id="slug" name="slug" x-model="slug" @input="touched = true" class="form-control @error('slug') is-invalid @enderror"
               minlength="{{ config('tenancy.slug.min') }}" maxlength="{{ config('tenancy.slug.max') }}" autocomplete="off" autocapitalize="none" spellcheck="false" required>
    </div>
    @error('slug')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
    <small class="form-hint">{{ __('Lowercase letters, numbers and hyphens. This becomes your menu link and cannot be changed later without reprinting QR codes.') }}</small>
</div>
