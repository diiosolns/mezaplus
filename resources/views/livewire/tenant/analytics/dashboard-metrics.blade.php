<div class="card">
    <div class="card-header">
        <h2 class="card-title me-auto">{{ __('How your restaurant is doing') }}</h2>
        <div class="btn-group btn-group-sm" role="group" aria-label="{{ __('Period') }}">
            <input type="radio" class="btn-check" id="dm-7" value="7" wire:model.live="days">
            <label class="btn btn-outline-secondary" for="dm-7">{{ __('7 days') }}</label>
            <input type="radio" class="btn-check" id="dm-30" value="30" wire:model.live="days">
            <label class="btn btn-outline-secondary" for="dm-30">{{ __('30 days') }}</label>
        </div>
    </div>
    <div class="card-body">
        @if ($error)
            <p class="text-secondary mb-0">{{ $error }}</p>
        @else
            <div class="row row-cards row-deck">
                @include('tenant.reports._tile', ['label' => __('QR scans'), 'value' => number_format($data['scans']), 'definition' => __('Scans of your QR codes (bots excluded). A scan is not a visit.')])
                @include('tenant.reports._tile', ['label' => __('Unique visitors'), 'value' => number_format($data['unique'] ?? $data['visitorDays']), 'definition' => __('Different browsers that opened your pages (browsers that ask not to be tracked are not counted).')])
                @include('tenant.reports._tile', ['label' => __('Verified visits'), 'value' => number_format($data['visits']), 'definition' => __('Visits recorded by staff with a receipt (reversed visits excluded). Scans are never visits.')])
                @include('tenant.reports._tile', ['label' => __('Vouchers redeemed'), 'value' => number_format($data['redeemed']), 'hint' => __(':claimed claimed', ['claimed' => number_format($data['claimed'])])])
            </div>
            <div class="mt-3">
                @include('tenant.reports._chart', ['series' => array_map(fn ($d) => (int) round((float) $d['qr.scans']), $data['series']), 'label' => __('QR scans')])
            </div>
            <div class="d-flex flex-wrap gap-2 align-items-center mt-2 small text-secondary">
                @if (! $filters->wholeRestaurant())<span><i class="ti ti-map-pin" aria-hidden="true"></i> {{ __('Your branches only') }}</span>@endif
                <span>{{ $data['updatedAt'] ? __('Updated :time', ['time' => $data['updatedAt']->setTimezone($tenant->timezone)->translatedFormat('j M, H:i')]) : __('Figures are prepared every hour.') }}</span>
                <a href="{{ route('tenant.reports.index', $tenant) }}" class="ms-auto">{{ __('All reports') }} <i class="ti ti-arrow-right" aria-hidden="true"></i></a>
            </div>
        @endif
    </div>
</div>
