@extends('layouts.tenant')
@section('title', __('Preview: :menu', ['menu' => $menu->name]))
@section('content')
<div class="alert alert-info" role="note">
    {{ __('Staff preview. Customers will see published menus through QR codes in a later update; drafts are never shown to them.') }}
</div>
<form method="GET" class="row g-2 align-items-end mb-3">
    <div class="col-sm-4">
        <label class="form-label" for="branch">{{ __('Branch') }}</label>
        <select id="branch" name="branch" class="form-select">
            <option value="">{{ __('Base prices (no branch)') }}</option>
            @foreach ($branches as $option)
                <option value="{{ $option->public_id }}" @selected($branch?->is($option))>{{ $option->name }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-sm-3">
        <label class="form-label" for="lang">{{ __('Language') }}</label>
        <select id="lang" name="lang" class="form-select">
            @foreach (\App\Support\Locales::supported() as $code => $language)
                <option value="{{ $code }}" @selected($locale === $code)>{{ $language }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-auto"><button type="submit" class="btn btn-outline-primary">{{ __('Show') }}</button></div>
    <div class="col-auto ms-auto"><a href="{{ route('tenant.menus.show', ['tenant' => $tenant, 'menu' => $menu]) }}" class="btn btn-outline-secondary">{{ __('Back to builder') }}</a></div>
</form>

<div class="mx-auto" style="max-width: 28rem" lang="{{ $locale }}">
    <div class="card">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-start">
                <h2 class="mb-1">{{ $view['name'] }}</h2>
                <span class="badge {{ $menu->status->badgeClass() }}">{{ $menu->status->label() }}</span>
            </div>
            @if ($view['description'])<p class="text-secondary">{{ $view['description'] }}</p>@endif

            @if ($view['featured'] !== [])
                <h3 class="mt-3">{{ __('Featured', [], $locale) }}</h3>
                @foreach ($view['featured'] as $item)
                    @include('tenant.menus._preview-item', ['item' => $item])
                @endforeach
            @endif

            @forelse ($view['categories'] as $category)
                <section class="mt-4">
                    @if ($category['image'])
                        <img src="{{ route('tenant.media.show', ['tenant' => $tenant, 'media' => $category['image']]) }}" alt="" class="w-100 rounded mb-2 object-fit-cover" style="max-height: 8rem" loading="lazy">
                    @endif
                    <h3 class="mb-0">{{ $category['name'] }}</h3>
                    @if ($category['description'])<p class="text-secondary small mb-1">{{ $category['description'] }}</p>@endif
                    @foreach ($category['items'] as $item)
                        @include('tenant.menus._preview-item', ['item' => $item])
                    @endforeach
                    @foreach ($category['children'] as $child)
                        <h4 class="mt-3 text-secondary">{{ $child['name'] }}</h4>
                        @foreach ($child['items'] as $item)
                            @include('tenant.menus._preview-item', ['item' => $item])
                        @endforeach
                    @endforeach
                </section>
            @empty
                <p class="text-secondary mt-3">{{ __('Nothing to show yet: add visible categories with active items.') }}</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
