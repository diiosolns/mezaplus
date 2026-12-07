@extends('layouts.platform')
@section('title', $plan ? __('Plan: :name', ['name' => $plan->name]) : __('New plan'))
@section('content')
<div class="mb-3"><a href="{{ route('platform.plans.index') }}"><i class="ti ti-arrow-left me-1" aria-hidden="true"></i>{{ __('All plans') }}</a></div>
<livewire:platform.subscription-plan-builder :plan="$plan" />
@endsection
