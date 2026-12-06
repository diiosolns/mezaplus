@extends('layouts.marketing')
@section('title', __('Request a demo'))
@section('content')
<div class="container-xl py-5">
    <div class="row g-4">
        <div class="col-lg-5">
            <h1 class="h1">{{ __('Request a demo') }}</h1>
            <p class="text-secondary">{{ __('We are preparing a pilot with a small number of restaurants. Tell us about your business and we will arrange a walkthrough of MezaPlus as it develops.') }}</p>
        </div>
        <div class="col-lg-7">
            <livewire:marketing.inquiry-form type="demo" />
        </div>
    </div>
</div>
@endsection
