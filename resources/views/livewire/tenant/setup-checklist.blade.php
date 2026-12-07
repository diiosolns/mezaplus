<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">{{ __('Getting started') }}</h2>
            <p class="card-subtitle">{{ __('Your restaurant setup progress.') }} {{ __(':percent% complete', ['percent' => $percent]) }}</p>
        </div>
        @can('settings.manage')
            <div class="card-actions">
                @if ($dismissed)
                    <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="restore">{{ __('Show checklist') }}</button>
                @else
                    <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="dismiss">{{ __('Hide checklist') }}</button>
                @endif
            </div>
        @endcan
    </div>
    @unless ($dismissed)
        <div class="progress progress-sm rounded-0" role="progressbar" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('Setup progress') }}">
            <div class="progress-bar {{ $ready ? 'bg-green' : '' }}" style="width: {{ $percent }}%"></div>
        </div>
        <div class="list-group list-group-flush">
            @foreach ($steps as $step)
                <div class="list-group-item d-flex align-items-center" wire:key="step-{{ $loop->index }}">
                    @if ($step['done'])
                        <span class="avatar avatar-sm bg-green-lt me-3"><i class="ti ti-check" aria-hidden="true"></i></span>
                    @else
                        <span class="avatar avatar-sm bg-secondary-lt me-3"><i class="ti ti-circle-dashed" aria-hidden="true"></i></span>
                    @endif
                    <div class="flex-fill">
                        <div>@if ($step['url'])<a href="{{ $step['url'] }}">{{ $step['label'] }}</a>@else{{ $step['label'] }}@endif</div>
                        @if ($step['detail'])<div class="text-secondary small">{{ $step['detail'] }}</div>@endif
                    </div>
                </div>
            @endforeach
        </div>
        @if ($setupUrl)
            <div class="card-footer"><a href="{{ $setupUrl }}">{{ __('Open restaurant setup') }}</a></div>
        @endif
    @endunless
</div>
