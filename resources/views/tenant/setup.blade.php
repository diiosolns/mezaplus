@extends('layouts.tenant')
@section('title', __('Restaurant setup'))
@section('content')
<div class="row row-cards">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">{{ $readiness->ready() ? __('Ready to publish') : __('Before you publish') }}</h2>
                    <p class="card-subtitle">{{ __(':percent% complete', ['percent' => $readiness->percent()]) }}</p>
                </div>
            </div>
            <div class="progress progress-sm rounded-0" role="progressbar" aria-valuenow="{{ $readiness->percent() }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('Setup progress') }}">
                <div class="progress-bar {{ $readiness->ready() ? 'bg-green' : '' }}" style="width: {{ $readiness->percent() }}%"></div>
            </div>
            <div class="list-group list-group-flush">
                @foreach ($readiness->items as $item)
                    <div class="list-group-item d-flex align-items-center">
                        <span class="avatar avatar-sm me-3 {{ $item->done ? 'bg-green-lt' : ($item->blocking ? 'bg-red-lt' : 'bg-secondary-lt') }}">
                            <i class="ti {{ $item->done ? 'ti-check' : ($item->blocking ? 'ti-alert-circle' : 'ti-circle-dashed') }}" aria-hidden="true"></i>
                        </span>
                        <div class="flex-fill">
                            <div>{{ $item->label }}</div>
                            <div class="small text-secondary">
                                {{ $item->done ? __('Done') : ($item->blocking ? __('Required to publish') : __('Recommended')) }}@if (! $item->done && $item->hint) · {{ $item->hint }}@endif
                            </div>
                        </div>
                        @if (! $item->done && $item->url)
                            <a href="{{ $item->url }}" class="btn btn-sm btn-outline-primary">{{ __('Fix') }}</a>
                        @endif
                    </div>
                @endforeach
            </div>
            <div class="card-footer text-secondary small">{{ __('Menus, QR codes and publishing arrive in the next releases; your draft menu is already created.') }}</div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card">
            <div class="card-body">
                <h2 class="card-title">{{ __('Created at registration') }}</h2>
                <dl class="mb-0">
                    <dt>{{ __('Primary branch') }}</dt>
                    <dd>{{ $primaryBranch?->name ?? '—' }}</dd>
                    <dt>{{ __('Draft menu') }}</dt>
                    <dd class="mb-0">{{ $draftMenu?->name ?? '—' }}</dd>
                </dl>
            </div>
        </div>
    </div>
</div>
@endsection
