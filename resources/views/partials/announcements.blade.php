{{-- Platform announcements (ADR-0021 §15): plain text, dismissible per user. Never breaks the page. --}}
@php
    $announcements = rescue(fn () => auth()->check() ? app(\App\Services\Platform\AnnouncementService::class)
        ->forWorkspace(auth()->user(), $currentTenant, app(\App\Support\TenantContext::class)->membership()) : collect(), collect(), report: false);
@endphp
@foreach ($announcements as $announcement)
    <div class="alert alert-info alert-dismissible" role="status">
        <div class="d-flex gap-2">
            <i class="ti ti-speakerphone fs-2" aria-hidden="true"></i>
            <div>
                <h2 class="alert-title">{{ $announcement->title }}</h2>
                <div class="text-secondary" style="white-space: pre-line">{{ $announcement->content }}</div>
            </div>
        </div>
        <form method="post" action="{{ route('tenant.announcements.dismiss', [$currentTenant, $announcement]) }}" class="position-absolute top-0 end-0 m-2">
            @csrf
            <button type="submit" class="btn-close" aria-label="{{ __('Dismiss') }}"></button>
        </form>
    </div>
@endforeach
