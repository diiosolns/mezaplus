@extends('layouts.platform')
@section('title', $ticket->subject)
@section('content')
@php $tz = config('mezaplus.display_timezone'); @endphp
<div class="row row-cards">
    <div class="col-lg-8">
        <div class="card">
            @foreach ($messages as $message)
                <div class="card-body @if (! $loop->first) border-top @endif @if ($message->author_side === 'platform') bg-azure-lt @endif">
                    <div class="small text-secondary mb-1">{{ $message->user?->name ?? '—' }} · {{ $message->author_side === 'platform' ? __('Support') : $tenant->name }} · {{ $message->created_at->setTimezone($tz)->format('j M Y H:i') }}</div>
                    <div style="white-space: pre-line">{{ $message->message }}</div>
                </div>
            @endforeach
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card mb-3"><div class="card-body">
            <dl class="mb-0">
                <dt>{{ __('Restaurant') }}</dt><dd>@can('platform.tenants.view')<a href="{{ route('platform.tenants.show', $tenant->public_id) }}">{{ $tenant->name }}</a>@else{{ $tenant->name }}@endcan</dd>
                <dt>{{ __('Opened by') }}</dt><dd>{{ $ticket->author?->name ?? '—' }}</dd>
                <dt>{{ __('Status') }}</dt><dd><span class="badge {{ $ticket->status->badgeClass() }}">{{ $ticket->status->label() }}</span></dd>
                <dt>{{ __('Priority') }}</dt><dd>{{ $ticket->priority->label() }}</dd>
                <dt>{{ __('Assigned') }}</dt><dd>{{ $ticket->assignee?->name ?? '—' }}</dd>
            </dl>
        </div></div>
        @if ($canManage)
            <form method="post" action="{{ route('platform.support.update', $ticket->public_id) }}" class="card">
                @csrf
                <div class="card-body">
                    <div class="mb-2">
                        <label class="form-label" for="p-message">{{ __('Reply to the restaurant') }}</label>
                        <textarea id="p-message" name="message" rows="5" maxlength="5000" class="form-control @error('message') is-invalid @enderror">{{ old('message') }}</textarea>
                        @error('message')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label" for="p-status">{{ __('Status') }}</label>
                            <select id="p-status" name="status" class="form-select">
                                <option value="">{{ __('Keep') }}</option>
                                @foreach ($statuses as $s)<option value="{{ $s->value }}">{{ $s->label() }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label" for="p-priority">{{ __('Priority') }}</label>
                            <select id="p-priority" name="priority" class="form-select">
                                <option value="">{{ __('Keep') }}</option>
                                @foreach ($priorities as $p)<option value="{{ $p->value }}">{{ $p->label() }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="p-assign">{{ __('Assign to') }}</label>
                            <select id="p-assign" name="assign" class="form-select @error('assign') is-invalid @enderror">
                                <option value="">{{ __('Keep') }}</option>
                                @foreach ($agents as $agent)<option value="{{ $agent->public_id }}">{{ $agent->name }}</option>@endforeach
                            </select>
                        </div>
                    </div>
                    @error('status')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                </div>
                <div class="card-footer"><button type="submit" class="btn btn-primary">{{ __('Update ticket') }}</button></div>
            </form>
        @endif
        <a href="{{ route('platform.support.index') }}" class="btn btn-link mt-2"><i class="ti ti-arrow-left" aria-hidden="true"></i> {{ __('All tickets') }}</a>
    </div>
</div>
@endsection
