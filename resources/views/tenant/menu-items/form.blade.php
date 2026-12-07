@extends('layouts.tenant')
@section('title', $item ? $item->name : __('New item'))
@section('content')
<div class="row row-cards">
    <div class="{{ $item ? 'col-lg-8' : 'col-12' }}">
        <livewire:tenant.menu.menu-item-form :item="$item" />
    </div>
    @if ($item)
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header">
                    <div>
                        <h2 class="card-title">{{ __('Photos') }}</h2>
                        <p class="card-subtitle">{{ __('Up to :count photos, at least :width × :height pixels. The main photo is shown first.', ['count' => $maxImages, 'width' => $rules['min_width'] ?? 400, 'height' => $rules['min_height'] ?? 300]) }}</p>
                    </div>
                </div>
                <div class="card-body">
                    <div class="row g-2">
                        @forelse ($item->images as $image)
                            <div class="col-6">
                                <div class="position-relative">
                                    <img src="{{ route('tenant.media.show', ['tenant' => $tenant, 'media' => $image->media]) }}" alt="{{ $image->media->alt_text ?? $item->name }}" class="w-100 rounded object-fit-cover" style="aspect-ratio: 4 / 3" loading="lazy">
                                    @if ($image->is_primary)<span class="badge bg-primary position-absolute top-0 start-0 m-1">{{ __('Main') }}</span>@endif
                                </div>
                                <div class="d-flex gap-1 mt-1">
                                    @unless ($image->is_primary)
                                        <form method="POST" action="{{ route('tenant.menu-items.images.primary', ['tenant' => $tenant, 'item' => $item, 'image' => $image]) }}">@csrf
                                            <button type="submit" class="btn btn-sm btn-ghost-primary">{{ __('Make main') }}</button>
                                        </form>
                                    @endunless
                                    <form method="POST" action="{{ route('tenant.menu-items.images.destroy', ['tenant' => $tenant, 'item' => $item, 'image' => $image]) }}" onsubmit="return confirm(@js(__('Remove this photo?')))">@csrf @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-ghost-danger">{{ __('Remove') }}</button>
                                    </form>
                                </div>
                            </div>
                        @empty
                            <p class="text-secondary">{{ __('No photos yet.') }}</p>
                        @endforelse
                    </div>
                </div>
                @if ($item->images->count() < $maxImages)
                    <form method="POST" action="{{ route('tenant.menu-items.images.store', ['tenant' => $tenant, 'item' => $item]) }}" enctype="multipart/form-data" class="card-footer" novalidate>
                        @csrf
                        <label class="form-label" for="image">{{ __('Add a photo') }}</label>
                        <input id="image" type="file" name="image" accept="image/jpeg,image/png,image/webp" class="form-control @error('image', 'images') is-invalid @enderror" required>
                        @error('image', 'images')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-hint">{{ __('JPEG, PNG or WebP, up to :size MB.', ['size' => round($maxKb / 1024, 1)]) }}</div>
                        <label class="form-label mt-2" for="alt_text">{{ __('Short description of the photo') }}</label>
                        <input id="alt_text" name="alt_text" class="form-control" maxlength="255">
                        <button type="submit" class="btn btn-outline-primary mt-2">{{ __('Upload photo') }}</button>
                    </form>
                @endif
            </div>
        </div>
    @endif
</div>
@endsection
