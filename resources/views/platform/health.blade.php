@extends('layouts.platform')
@section('title', __('Health'))
@section('content')
<div class="row row-cards mb-3">
    @include('tenant.reports._tile', ['label' => __('Jobs waiting'), 'value' => number_format($backlog['waiting']), 'hint' => $backlog['oldest_minutes'] !== null ? __('Oldest waiting :minutes min', ['minutes' => $backlog['oldest_minutes']]) : __('Queue: :driver', ['driver' => $backlog['driver']])])
    @include('tenant.reports._tile', ['label' => __('Failed jobs'), 'value' => number_format($failedCount)])
    @include('tenant.reports._tile', ['label' => __('Overdue tasks'), 'value' => number_format(collect($tasks)->where('overdue', true)->count())])
    @include('tenant.reports._tile', ['label' => __('Errors in the last 24 hours'), 'value' => number_format($logErrors['count'])])
</div>
@if ($backup['stale'])<div class="alert alert-danger" role="alert"><i class="ti ti-database-off me-1" aria-hidden="true"></i>{{ $backup['at'] ? __('The newest backup is older than a day. Check the backups:daily task below.') : __('No backup has been taken on this server yet. Run php artisan backup:run.') }}</div>@endif

<div class="row row-cards mb-3">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><h2 class="card-title">{{ __('Backups') }}</h2></div>
            <div class="card-body">
                @if ($backup['latest'])
                    @php $m = $backup['latest']['manifest']; @endphp
                    <dl class="row mb-0 small">
                        <dt class="col-5">{{ __('Newest') }}</dt><dd class="col-7">{{ $backup['at']->setTimezone(config('mezaplus.display_timezone'))->format('j M Y H:i') }}</dd>
                        <dt class="col-5">{{ __('Size') }}</dt><dd class="col-7">{{ number_format($backup['latest']['bytes'] / 1048576, 1) }} MB</dd>
                        <dt class="col-5">{{ __('Tables / rows') }}</dt><dd class="col-7">{{ count($m['tables']) }} / {{ number_format(array_sum($m['tables'])) }}</dd>
                        <dt class="col-5">{{ __('Method') }}</dt><dd class="col-7"><code>{{ $m['method'] }}</code></dd>
                        <dt class="col-5">{{ __('Kept on this server') }}</dt><dd class="col-7">{{ $backup['count'] }}</dd>
                    </dl>
                @else
                    <p class="text-secondary mb-0">{{ __('No backups yet.') }}</p>
                @endif
                <p class="text-secondary small mt-2 mb-0">
                    {{ $backup['verify_configured'] ? __('A restore check runs every Sunday (backups:verify).') : __('The weekly restore check is not set up (BACKUP_VERIFY_DATABASE).') }}
                    {{ __('Copy backups off this server regularly; see the operations guide.') }}
                </p>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><h2 class="card-title">{{ __('Latest errors') }}</h2></div>
            @if ($logErrors['latest'] === [])
                <div class="card-body text-secondary">{{ $logErrors['files'] === 0 ? __('No log file found.') : __('No errors in the last 24 hours.') }}</div>
            @else
                <ul class="list-group list-group-flush small">
                    @foreach ($logErrors['latest'] as $entry)
                        <li class="list-group-item"><span class="badge bg-red-lt me-1">{{ $entry['level'] }}</span>
                            <span class="text-secondary">{{ \Illuminate\Support\Carbon::parse($entry['at'])->setTimezone(config('mezaplus.display_timezone'))->format('j M H:i') }}</span>
                            <div class="text-break">{{ $entry['message'] }}</div></li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
</div>
@if ($backlog['warning'])<div class="alert alert-warning" role="alert"><i class="ti ti-alert-triangle me-1" aria-hidden="true"></i>{{ __('Jobs are waiting longer than expected. Check that the queue worker cron job is running.') }}</div>@endif

<div class="card mb-3">
    <div class="card-header"><h2 class="card-title">{{ __('Scheduled tasks') }}</h2></div>
    <div class="table-responsive">
        <table class="table table-vcenter card-table table-sm">
            <thead><tr><th>{{ __('Task') }}</th><th>{{ __('Expected every') }}</th><th>{{ __('Last queued') }}</th><th>{{ __('Last finished') }}</th><th>{{ __('Result') }}</th><th>{{ __('Last success') }}</th></tr></thead>
            <tbody>
                @foreach ($tasks as $t)
                    @php $run = $t['run']; $tz = config('mezaplus.display_timezone'); @endphp
                    <tr>
                        <td><code>{{ $t['task'] }}</code></td>
                        <td class="small">{{ $t['every'] >= 10080 ? __('week') : ($t['every'] >= 1440 ? __('day') : ($t['every'] >= 60 ? trans_choice(':count hour|:count hours', intdiv($t['every'], 60)) : trans_choice(':count minute|:count minutes', $t['every']))) }}</td>
                        <td class="small">{{ $run?->last_started_at?->setTimezone($tz)->format('j M H:i') ?? '—' }}</td>
                        <td class="small">{{ $run?->last_finished_at?->setTimezone($tz)->format('j M H:i') ?? '—' }}@if ($run?->last_duration_ms !== null) <span class="text-secondary">({{ number_format($run->last_duration_ms) }} ms)</span>@endif</td>
                        <td>
                            @if ($run?->last_status === 'failed')
                                <span class="badge bg-red-lt" title="{{ $run->last_error }}"><i class="ti ti-x" aria-hidden="true"></i> {{ __('Failed') }}</span>
                            @elseif ($run?->last_status === 'success')
                                <span class="badge bg-green-lt"><i class="ti ti-check" aria-hidden="true"></i> {{ __('Succeeded') }}</span>
                            @else
                                <span class="badge bg-secondary-lt">{{ __('Not run yet') }}</span>
                            @endif
                        </td>
                        <td class="small">
                            {{ $run?->last_success_at?->setTimezone($tz)->format('j M H:i') ?? '—' }}
                            @if ($t['overdue'])<span class="badge bg-yellow-lt ms-1"><i class="ti ti-clock-exclamation" aria-hidden="true"></i> {{ __('Overdue') }}</span>@endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="card-footer small text-secondary">{{ __('A task is overdue when it has not succeeded within twice its interval plus 10 minutes. Backups are checked in Phase 12.') }}</div>
</div>

<div class="card">
    <div class="card-header"><h2 class="card-title">{{ __('Failed jobs') }}</h2></div>
    <div class="table-responsive">
        <table class="table table-vcenter card-table table-sm">
            <thead><tr><th>{{ __('Job') }}</th><th>{{ __('Queue') }}</th><th>{{ __('Failed at') }}</th><th>{{ __('Error') }}</th>@if ($canManage)<th></th>@endif</tr></thead>
            <tbody>
                @forelse ($failed as $job)
                    <tr>
                        <td><code>{{ $job['job'] }}</code></td>
                        <td class="small">{{ $job['queue'] }}</td>
                        <td class="small text-nowrap">{{ \Carbon\Carbon::parse($job['failed_at'], 'UTC')->setTimezone(config('mezaplus.display_timezone'))->format('j M H:i') }}</td>
                        <td class="small text-secondary text-break" style="max-width: 28rem">{{ $job['error'] }}</td>
                        @if ($canManage)
                            <td class="text-nowrap">
                                <form method="post" action="{{ route('platform.health.retry', $job['uuid']) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-primary">{{ __('Retry') }}</button></form>
                                <form method="post" action="{{ route('platform.health.forget', $job['uuid']) }}" class="d-inline">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">{{ __('Delete') }}</button></form>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-secondary py-3">{{ __('No failed jobs.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-footer small text-secondary">{{ __('Job contents are never shown: they can hold personal data. Retrying and deleting are recorded in the audit log.') }}</div>
</div>
@endsection
