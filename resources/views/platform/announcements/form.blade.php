@extends('layouts.platform')
@section('title', $announcement ? __('Edit announcement') : __('New announcement'))
@section('content')
@php
    $v = fn (string $key, $default = null) => old($key, $default);
    $fmt = fn ($t) => $t?->setTimezone($timezone)->format('Y-m-d\TH:i');
    $locked = $announcement?->status === \App\Enums\Platform\AnnouncementStatus::Archived;
@endphp
<form method="post" action="{{ $announcement ? route('platform.announcements.update', $announcement) : route('platform.announcements.store') }}" class="card" style="max-width: 48rem" x-data="{ audience: @js($v('audience', $announcement?->audience->value ?? 'all')) }">
    @csrf @if ($announcement) @method('PUT') @endif
    <div class="card-body">
        <div class="mb-3">
            <label class="form-label" for="a-title">{{ __('Title') }}</label>
            <input id="a-title" name="title" value="{{ $v('title', $announcement?->title) }}" maxlength="120" class="form-control @error('title') is-invalid @enderror" required @disabled($locked)>
            @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="mb-3">
            <label class="form-label" for="a-content">{{ __('Message (plain text)') }}</label>
            <textarea id="a-content" name="content" rows="5" maxlength="2000" class="form-control @error('content') is-invalid @enderror" required @disabled($locked)>{{ $v('content', $announcement?->content) }}</textarea>
            @error('content')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="mb-3">
            <label class="form-label" for="a-audience">{{ __('Who sees it') }}</label>
            <select id="a-audience" name="audience" class="form-select" x-model="audience" @disabled($locked)>
                @foreach ($audiences as $aud)<option value="{{ $aud->value }}">{{ $aud->label() }}</option>@endforeach
            </select>
        </div>
        <fieldset class="mb-3" x-show="audience === 'plans'">
            <legend class="form-label">{{ __('Plans') }}</legend>
            @foreach ($plans as $plan)
                <label class="form-check form-check-inline">
                    <input type="checkbox" class="form-check-input" name="plans[]" value="{{ $plan->code }}" @checked(in_array($plan->code, $v('plans', $announcement?->plan_codes ?? []), true)) @disabled($locked)>
                    <span class="form-check-label">{{ $plan->name }}</span>
                </label>
            @endforeach
            @error('plans')<div class="text-danger small">{{ $message }}</div>@enderror
        </fieldset>
        <div class="row g-2">
            <div class="col-md-6">
                <label class="form-label" for="a-start">{{ __('Show from (:zone)', ['zone' => $timezone]) }}</label>
                <input id="a-start" type="datetime-local" name="starts_at" value="{{ $v('starts_at', $fmt($announcement?->starts_at)) }}" class="form-control" @disabled($locked)>
                <div class="form-hint">{{ __('Empty: from now.') }}</div>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="a-end">{{ __('Show until (optional)') }}</label>
                <input id="a-end" type="datetime-local" name="ends_at" value="{{ $v('ends_at', $fmt($announcement?->ends_at)) }}" class="form-control @error('ends_at') is-invalid @enderror" @disabled($locked)>
                @error('ends_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>
    </div>
    @unless ($locked)
        <div class="card-footer d-flex gap-2">
            <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
            <span class="small text-secondary align-self-center">{{ __('Saved announcements stay drafts until you publish them from the list.') }}</span>
        </div>
    @endunless
</form>
<a href="{{ route('platform.announcements.index') }}" class="btn btn-link mt-2"><i class="ti ti-arrow-left" aria-hidden="true"></i> {{ __('All announcements') }}</a>
@endsection
