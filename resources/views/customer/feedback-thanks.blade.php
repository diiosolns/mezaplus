@extends('layouts.portal')
@section('title', __('Thank you'))
@section('content')
<div class="text-center py-3">
    <i class="ti ti-heart-handshake fs-1 text-brand" aria-hidden="true"></i>
    <h1 class="mt-2">{{ __('Thank you!') }}</h1>
    <p class="text-secondary">
        @if ($duplicate)
            {{ __('You already left feedback today. Thank you for taking the time.') }}
        @else
            {{ __(':restaurant has received your feedback.', ['restaurant' => $tenant->name]) }}
        @endif
        @if ($signedIn) {{ __('Replies appear in My account.') }} @endif
    </p>
</div>

@if ($links->isNotEmpty())
    <div class="card mb-3">
        <div class="card-body">
            <p class="mb-2">{{ __('You can also share your experience on a review site:') }}</p>
            <div class="d-grid gap-2">
                @foreach ($links as $link)
                    <a href="{{ $link->url }}" class="btn btn-outline-secondary" target="_blank" rel="noopener noreferrer nofollow">
                        <i class="ti {{ $link->provider->icon() }} me-1" aria-hidden="true"></i>{{ $link->displayLabel() }}
                    </a>
                @endforeach
            </div>
        </div>
    </div>
@endif

<div class="text-center">
    <a href="{{ route('customer.restaurant', ['restaurant' => $tenant->slug] + $query) }}" class="btn btn-link">{{ __('Back to the restaurant') }}</a>
</div>
@endsection
