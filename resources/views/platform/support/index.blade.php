@extends('layouts.platform')
@section('title', __('Support'))
@section('content')
<div class="card">
    <form method="get" class="card-body border-bottom py-3 d-flex flex-wrap gap-2 align-items-center">
        <label class="visually-hidden" for="s-status">{{ __('Status') }}</label>
        <select id="s-status" name="status" class="form-select w-auto" onchange="this.form.submit()">
            <option value="">{{ __('Open tickets') }}</option>
            @foreach ($statuses as $s)<option value="{{ $s->value }}" @selected(request('status') === $s->value)>{{ $s->label() }}</option>@endforeach
        </select>
        <label class="form-check mb-0"><input type="checkbox" class="form-check-input" name="mine" value="1" @checked(request('mine') === '1') onchange="this.form.submit()"><span class="form-check-label">{{ __('Assigned to me') }}</span></label>
    </form>
    <div class="table-responsive">
        <table class="table table-vcenter card-table">
            <thead><tr><th>{{ __('Subject') }}</th><th>{{ __('Restaurant') }}</th><th>{{ __('Priority') }}</th><th>{{ __('Status') }}</th><th>{{ __('Assigned') }}</th><th>{{ __('Last message') }}</th></tr></thead>
            <tbody>
                @forelse ($tickets as $ticket)
                    <tr>
                        <td><a href="{{ route('platform.support.show', $ticket->public_id) }}">{{ $ticket->subject }}</a></td>
                        <td class="small">{{ $tenantNames[$ticket->tenant_id] ?? '—' }}</td>
                        <td><span class="badge {{ $ticket->priority->badgeClass() }}">{{ $ticket->priority->label() }}</span></td>
                        <td><span class="badge {{ $ticket->status->badgeClass() }}">{{ $ticket->status->label() }}</span></td>
                        <td class="small">{{ $ticket->assignee?->name ?? '—' }}</td>
                        <td class="small text-nowrap">{{ $ticket->last_message_at->setTimezone(config('mezaplus.display_timezone'))->format('j M H:i') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-secondary py-4">{{ __('No tickets.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($tickets->hasPages())<div class="card-footer">{{ $tickets->links() }}</div>@endif
</div>
<p class="small text-secondary mt-2">{{ __('Opening a ticket is recorded in the restaurant\'s audit log as support access. Support never signs in as a restaurant user.') }}</p>
@endsection
