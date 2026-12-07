@extends('layouts.marketing')
@section('title', __('Invitation not valid'))
@section('content')
<div class="container container-tight py-5">
    <div class="empty">
        <div class="empty-icon"><i class="ti ti-mail-off fs-1" aria-hidden="true"></i></div>
        <p class="empty-title">{{ __('This invitation is no longer valid.') }}</p>
        <p class="empty-subtitle text-secondary">{{ __('It may have expired, been used already, or been withdrawn. Ask the restaurant to send you a new invitation.') }}</p>
        <div class="empty-action"><a href="{{ route('home') }}" class="btn btn-primary">{{ __('Go to the home page') }}</a></div>
    </div>
</div>
@endsection
