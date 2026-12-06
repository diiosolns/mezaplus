@extends('layouts.tenant')
@section('title', __('Profile'))
@section('content')
@unless (auth()->user()->hasVerifiedEmail())
    <div class="alert alert-warning" role="alert">
        {{ __('Your email address is not verified.') }}
        <a href="{{ route('verification.notice') }}" class="alert-link">{{ __('Verify now') }}</a>
    </div>
@endunless
<div class="row row-cards">
    <div class="col-lg-6"><livewire:account.update-profile-information /></div>
    <div class="col-lg-6"><livewire:account.update-password /></div>
    <div class="col-lg-6"><livewire:account.update-preferences /></div>
</div>
@endsection
