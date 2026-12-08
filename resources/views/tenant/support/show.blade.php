@extends('layouts.tenant')
@section('title', $ticket->subject)
@section('content')
<div class="row row-cards">
    <div class="col-lg-8">
        <div class="card">
            @foreach ($ticket->messages as $message)
                <div class="card-body @if (! $loop->first) border-top @endif @if ($message->author_side === 'platform') bg-azure-lt @endif">
                    <div class="small text-secondary mb-1">
                        {{ $message->author_side === 'platform' ? __('MezaPlus support') : ($message->user?->name ?? '—') }} · {{ $message->created_at->setTimezone($tenant->timezone)->format('j M Y H:i') }}
                    </div>
                    <div style="white-space: pre-line">{{ $message->message }}</div>
                </div>
            @endforeach
            @if ($canReply && $ticket->status !== \App\Enums\Platform\TicketStatus::Closed)
                <form method="post" action="{{ route('tenant.support.reply', [$tenant, $ticket]) }}" class="card-body border-top">
                    @csrf
                    <label class="form-label" for="reply">{{ __('Reply') }}</label>
                    <textarea id="reply" name="message" rows="4" maxlength="5000" class="form-control @error('message') is-invalid @enderror" required>{{ old('message') }}</textarea>
                    @error('message')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <button type="submit" class="btn btn-primary mt-2">{{ __('Send reply') }}</button>
                </form>
            @endif
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card"><div class="card-body">
            <dl class="mb-0">
                <dt>{{ __('Status') }}</dt><dd><span class="badge {{ $ticket->status->badgeClass() }}">{{ $ticket->status->label() }}</span></dd>
                <dt>{{ __('Priority') }}</dt><dd>{{ $ticket->priority->label() }}</dd>
                <dt>{{ __('Opened by') }}</dt><dd>{{ $ticket->author?->name ?? '—' }}, {{ $ticket->created_at->setTimezone($tenant->timezone)->format('j M Y') }}</dd>
            </dl>
        </div></div>
        <a href="{{ route('tenant.support.index', $tenant) }}" class="btn btn-link mt-2"><i class="ti ti-arrow-left" aria-hidden="true"></i> {{ __('All tickets') }}</a>
    </div>
</div>
@endsection
