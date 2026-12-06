@extends('layouts.platform')
@section('title', __('Dashboard'))
@section('content')
<div class="row row-cards">
    <div class="col-md-6 col-xl-4">
        <div class="card">
            <div class="card-body">
                <h2 class="card-title">{{ __('Public contact details') }}</h2>
                <p class="mb-1"><i class="ti ti-phone me-1" aria-hidden="true"></i>{{ $contact->phoneDisplay() }}</p>
                <p class="mb-3"><i class="ti ti-mail me-1" aria-hidden="true"></i>{{ $contact->email }}</p>
                @can('platform.settings.manage')
                    <a href="{{ route('platform.settings.index') }}" class="btn btn-outline-primary">{{ __('Edit') }}</a>
                @endcan
            </div>
        </div>
    </div>
</div>
@endsection
