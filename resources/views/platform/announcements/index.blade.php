@extends('layouts.platform')
@section('title', __('Announcements'))
@section('content')
<div class="mb-3"><a href="{{ route('platform.announcements.create') }}" class="btn btn-primary"><i class="ti ti-plus me-1" aria-hidden="true"></i>{{ __('New announcement') }}</a></div>
<div class="card">
    <div class="table-responsive">
        <table class="table table-vcenter card-table">
            <thead><tr><th>{{ __('Title') }}</th><th>{{ __('Audience') }}</th><th>{{ __('Shown') }}</th><th>{{ __('State') }}</th><th></th></tr></thead>
            <tbody>
                @forelse ($announcements as $a)
                    @php $tz = config('mezaplus.display_timezone'); $state = $a->state(); @endphp
                    <tr>
                        <td><a href="{{ route('platform.announcements.edit', $a) }}">{{ $a->title }}</a></td>
                        <td class="small">{{ $a->audience->label() }}@if ($a->plan_codes) ({{ implode(', ', $a->plan_codes) }})@endif</td>
                        <td class="small">{{ $a->starts_at->setTimezone($tz)->format('j M Y H:i') }} – {{ $a->ends_at?->setTimezone($tz)->format('j M Y H:i') ?? __('no end') }}</td>
                        <td><span class="badge {{ ['live' => 'bg-green-lt', 'scheduled' => 'bg-blue-lt', 'draft' => 'bg-secondary-lt', 'ended' => 'bg-secondary-lt', 'archived' => 'bg-secondary-lt'][$state] }}">{{ __(ucfirst($state)) }}</span></td>
                        <td class="text-end text-nowrap">
                            @if ($a->status === \App\Enums\Platform\AnnouncementStatus::Draft)
                                <form method="post" action="{{ route('platform.announcements.publish', $a) }}" class="d-inline">@csrf<button class="btn btn-sm btn-primary">{{ __('Publish') }}</button></form>
                            @endif
                            @if ($a->status !== \App\Enums\Platform\AnnouncementStatus::Archived)
                                <form method="post" action="{{ route('platform.announcements.archive', $a) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-secondary">{{ __('Archive') }}</button></form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-secondary py-4">{{ __('No announcements yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($announcements->hasPages())<div class="card-footer">{{ $announcements->links() }}</div>@endif
</div>
@endsection
