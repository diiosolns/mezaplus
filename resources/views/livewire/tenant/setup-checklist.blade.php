<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">{{ __('Getting started') }}</h2>
            <p class="card-subtitle">{{ __('Your restaurant setup progress.') }}</p>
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
        <div class="list-group list-group-flush">
            @foreach ($steps as $step)
                <div class="list-group-item d-flex align-items-center" wire:key="step-{{ $loop->index }}">
                    @if ($step['done'])
                        <span class="avatar avatar-sm bg-green-lt me-3"><i class="ti ti-check" aria-hidden="true"></i></span>
                    @else
                        <span class="avatar avatar-sm bg-secondary-lt me-3"><i class="ti ti-circle-dashed" aria-hidden="true"></i></span>
                    @endif
                    <div class="flex-fill">
                        <div>{{ $step['label'] }}</div>
                        @if ($step['detail'])<div class="text-secondary small">{{ $step['detail'] }}</div>@endif
                    </div>
                </div>
            @endforeach
        </div>
    @endunless
</div>
