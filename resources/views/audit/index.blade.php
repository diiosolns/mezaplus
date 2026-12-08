@extends($layout)
@section('title', __('Audit log'))
@section('content')
<div class="card">
    <form method="get" class="card-body border-bottom py-3">
        <div class="row g-2 align-items-end">
            @if ($platform)
                <div class="col-md-3">
                    <label class="form-label" for="a-tenant">{{ __('Restaurant (address)') }}</label>
                    <input id="a-tenant" name="tenant" value="{{ request('tenant') }}" class="form-control" maxlength="50" placeholder="{{ __('All, or e.g. mama-lishe') }}">
                </div>
            @endif
            <div class="col-md-3">
                <label class="form-label" for="a-action">{{ __('Action starts with') }}</label>
                <input id="a-action" name="action" value="{{ request('action') }}" class="form-control" maxlength="60" placeholder="feedback.">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="a-actor">{{ __('Done by') }}</label>
                <select id="a-actor" name="actor" class="form-select">
                    <option value="">{{ __('Anyone') }}</option>
                    @foreach (['user' => __('Staff'), 'customer' => __('Customer'), 'system' => __('System')] as $value => $label)<option value="{{ $value }}" @selected(request('actor') === $value)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label" for="a-from">{{ __('From') }}</label>
                <input id="a-from" type="date" name="from" value="{{ request('from') }}" class="form-control">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label" for="a-to">{{ __('To') }}</label>
                <input id="a-to" type="date" name="to" value="{{ request('to') }}" class="form-control">
            </div>
            <div class="col-auto"><button type="submit" class="btn btn-primary">{{ __('Filter') }}</button></div>
        </div>
    </form>
    <div class="table-responsive">
        <table class="table table-vcenter card-table table-sm">
            <thead><tr><th>{{ __('When') }}</th>@if ($platform)<th>{{ __('Restaurant') }}</th>@endif<th>{{ __('Action') }}</th><th>{{ __('Done by') }}</th><th>{{ __('Subject') }}</th><th>{{ __('Details') }}</th></tr></thead>
            <tbody>
                @forelse ($logs as $log)
                    <tr>
                        <td class="text-nowrap small">{{ $log->occurred_at->setTimezone($timezone)->format('j M Y H:i') }}</td>
                        @if ($platform)<td class="small">{{ $log->tenant_id ? ($tenantNames[$log->tenant_id] ?? '#'.$log->tenant_id) : __('Platform') }}</td>@endif
                        <td><code>{{ $log->action }}</code></td>
                        <td class="small">{{ $log->actor_type === 'user' ? ($log->actor?->name ?? '—') : ($log->actor_type === 'customer' ? __('Customer') : __('System')) }}</td>
                        <td class="small text-secondary">{{ $log->subject_type ? $log->subject_type.' #'.$log->subject_id : '—' }}</td>
                        <td class="small text-secondary text-break" style="max-width: 24rem">{{ $log->metadata ? \Illuminate\Support\Str::limit(json_encode($log->metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 160) : '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $platform ? 6 : 5 }}" class="text-center text-secondary py-4">{{ __('No entries match.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($logs->hasPages())<div class="card-footer">{{ $logs->links() }}</div>@endif
</div>
<p class="small text-secondary mt-2">{{ __('The audit log cannot be changed or deleted. Times are shown in :zone.', ['zone' => $timezone]) }}</p>
@endsection
