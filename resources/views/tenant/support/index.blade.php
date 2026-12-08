@extends('layouts.tenant')
@section('title', __('Support'))
@section('content')
<div class="row row-cards">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header"><h2 class="card-title">{{ __('Your tickets') }}</h2></div>
            <div class="list-group list-group-flush">
                @forelse ($tickets as $ticket)
                    <a href="{{ route('tenant.support.show', [$tenant, $ticket]) }}" class="list-group-item list-group-item-action">
                        <div class="d-flex align-items-center gap-2">
                            <span class="fw-medium text-truncate me-auto">{{ $ticket->subject }}</span>
                            <span class="badge {{ $ticket->status->badgeClass() }}">{{ $ticket->status->label() }}</span>
                        </div>
                        <div class="small text-secondary">{{ $ticket->priority->label() }} · {{ __('Last message :time', ['time' => $ticket->last_message_at->setTimezone($tenant->timezone)->format('j M H:i')]) }}</div>
                    </a>
                @empty
                    <div class="list-group-item text-secondary">{{ __('No tickets yet.') }}</div>
                @endforelse
            </div>
            @if ($tickets->hasPages())<div class="card-footer">{{ $tickets->links() }}</div>@endif
        </div>
    </div>
    <div class="col-lg-5">
        @if ($canOpen)
            <form method="post" action="{{ route('tenant.support.store', $tenant) }}" class="card">
                @csrf
                <div class="card-header"><h2 class="card-title">{{ __('Ask the MezaPlus team') }}</h2></div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label" for="t-subject">{{ __('Subject') }}</label>
                        <input id="t-subject" name="subject" value="{{ old('subject') }}" maxlength="150" class="form-control @error('subject') is-invalid @enderror" required>
                        @error('subject')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="t-priority">{{ __('Priority') }}</label>
                        <select id="t-priority" name="priority" class="form-select">
                            @foreach ($priorities as $p)<option value="{{ $p->value }}" @selected(old('priority', 'normal') === $p->value)>{{ $p->label() }}</option>@endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="t-message">{{ __('How can we help?') }}</label>
                        <textarea id="t-message" name="message" rows="6" maxlength="5000" class="form-control @error('message') is-invalid @enderror" required>{{ old('message') }}</textarea>
                        @error('message')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-hint">{{ __('Text only. Never send passwords or customer contact details.') }}</div>
                    </div>
                    @error('limit')<div class="text-danger small">{{ $message }}</div>@enderror
                </div>
                <div class="card-footer"><button type="submit" class="btn btn-primary">{{ __('Send') }}</button></div>
            </form>
        @else
            <div class="card"><div class="card-body text-secondary">{{ __('Owners and staff who manage settings can open support tickets.') }}</div></div>
        @endif
        <p class="small text-secondary mt-2">{{ __('MezaPlus support can read your tickets and your restaurant details to help you; every time they do, it is recorded in your audit log. Support never signs in as you.') }}</p>
    </div>
</div>
@endsection
