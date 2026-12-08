@extends('layouts.tenant')
@section('title', __('Award loyalty'))
@section('content')
<div class="row row-cards">
    <div class="col-lg-7">
        @if ($program === null)
            <div class="alert alert-secondary" role="status">{{ __('There is no active loyalty programme. Customers earn when a programme is running.') }}</div>
        @else
            <livewire:tenant.loyalty.points-award-form />
        @endif
    </div>
    @if ($program)
        <div class="col-lg-5">
            <div class="card">
                <div class="card-body">
                    <h2 class="card-title">{{ $program->name }}</h2>
                    <p class="mb-1">{{ $program->earningSummary() }}</p>
                    @if ($program->min_spend !== null)<p class="small text-secondary mb-1">{{ __('Minimum spend :amount', ['amount' => \App\Support\Money::format((string) $program->min_spend)]) }}</p>@endif
                    <p class="small text-secondary mb-0">{{ __('Recording a visit on the Visits page earns too; you do not need to do both.') }}</p>
                </div>
            </div>
        </div>
    @endif
</div>
@endsection
