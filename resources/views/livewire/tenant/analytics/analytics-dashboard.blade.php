<div x-data="{ advancedOpen: false }">
    {{-- Filters: one row above the figures (ADR-0021 §22). --}}
    <div class="card mb-3">
        <div class="card-body">
            <div class="row g-2 align-items-end">
                <div class="col-sm-6 col-lg-3">
                    <label class="form-label" for="r-period">{{ __('Period') }}</label>
                    <select id="r-period" wire:model.live="period" class="form-select">
                        <option value="7">{{ __('Last 7 days') }}</option>
                        <option value="30">{{ __('Last 30 days') }}</option>
                        <option value="90">{{ __('Last 90 days') }}</option>
                        <option value="custom">{{ __('Choose dates') }}</option>
                    </select>
                </div>
                @if ($period === 'custom')
                    <div class="col-6 col-lg-2">
                        <label class="form-label" for="r-from">{{ __('From') }}</label>
                        <input id="r-from" type="date" wire:model.live.debounce.500ms="from" class="form-control">
                    </div>
                    <div class="col-6 col-lg-2">
                        <label class="form-label" for="r-to">{{ __('To') }}</label>
                        <input id="r-to" type="date" wire:model.live.debounce.500ms="to" class="form-control">
                    </div>
                @endif
                @if ($branchOptions->count() > 1 || ! $allBranches)
                    <div class="col-sm-6 col-lg-2">
                        <label class="form-label" for="r-branch">{{ __('Branch') }}</label>
                        <select id="r-branch" wire:model.live="branch" class="form-select" @disabled($branches !== [])>
                            <option value="">{{ $allBranches ? __('Whole restaurant') : __('All my branches') }}</option>
                            @foreach ($branchOptions as $option)<option value="{{ $option->public_id }}">{{ $option->name }}</option>@endforeach
                        </select>
                    </div>
                @endif
                @if ($campaigns->isNotEmpty())
                    <div class="col-sm-6 col-lg-3">
                        <label class="form-label" for="r-campaign">{{ __('Offer') }}</label>
                        <select id="r-campaign" wire:model.live="campaign" class="form-select">
                            <option value="">{{ __('All offers') }}</option>
                            @foreach ($campaigns as $c)<option value="{{ $c->public_id }}">{{ $c->name }}</option>@endforeach
                        </select>
                    </div>
                @endif
                <div class="col-auto">
                    @if ($advanced)
                        <button type="button" class="btn btn-outline-secondary" x-on:click="advancedOpen = true"><i class="ti ti-adjustments-horizontal me-1" aria-hidden="true"></i>{{ __('Advanced') }}@if ($branches !== []) <span class="badge bg-primary-lt ms-1">{{ count($branches) }}</span>@endif</button>
                    @else
                        <span class="small text-secondary">{{ __('Advanced analytics (Business and Premium plans) adds branch comparison, staff activity and older history.') }}</span>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- Advanced modal (Advanced analytics only). --}}
    @if ($advanced)
        <div class="modal modal-blur" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="adv-title" x-bind:class="{ 'd-block': advancedOpen }" x-on:click.self="advancedOpen = false" x-on:keydown.escape.window="advancedOpen = false" style="background: rgba(0,0,0,.35)">
            <div class="modal-dialog modal-dialog-centered" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <h2 class="modal-title" id="adv-title">{{ __('Advanced filters') }}</h2>
                        <button type="button" class="btn-close" aria-label="{{ __('Close') }}" x-on:click="advancedOpen = false"></button>
                    </div>
                    <div class="modal-body">
                        <fieldset class="mb-3">
                            <legend class="form-label">{{ __('Branches to include') }}</legend>
                            @foreach ($branchOptions as $option)
                                <label class="form-check">
                                    <input type="checkbox" class="form-check-input" value="{{ $option->public_id }}" wire:model.live="branches">
                                    <span class="form-check-label">{{ $option->name }}</span>
                                </label>
                            @endforeach
                            <div class="form-hint">{{ __('Leave all unticked for the whole restaurant (or all your branches).') }}</div>
                        </fieldset>
                        <p class="small text-secondary mb-0">{{ __('With Advanced analytics you can choose any dates up to 366 days long, including periods older than 90 days ("Choose dates" in the period list).') }}</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-link" wire:click="clearAdvanced">{{ __('Clear') }}</button>
                        <button type="button" class="btn btn-primary" x-on:click="advancedOpen = false">{{ __('Done') }}</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if ($error)
        <div class="alert alert-warning" role="alert">{{ $error }}</div>
    @else
        <p class="small text-secondary">
            {{ __(':from to :to', ['from' => \Carbon\CarbonImmutable::parse($filters->from)->translatedFormat('j M Y'), 'to' => \Carbon\CarbonImmutable::parse($filters->to)->translatedFormat('j M Y')]) }}
            · {{ $filters->wholeRestaurant() ? __('Whole restaurant') : trans_choice(':count branch|:count branches', count($filters->branchIds)) }}
            · {{ __('Days follow :zone.', ['zone' => $tenant->timezone]) }}
            · {{ $data['updatedAt'] ? __('Updated :time', ['time' => $data['updatedAt']->setTimezone($tenant->timezone)->translatedFormat('j M, H:i')]) : __('Figures are prepared every hour.') }}
        </p>

        <h2 class="h3">{{ __('Engagement') }}</h2>
        <div class="row row-cards row-deck mb-3">
            @include('tenant.reports._tile', ['label' => __('QR scans'), 'value' => number_format($data['scans']), 'definition' => __('Scans of your QR codes (bots excluded). A scan is not a visit.')])
            @if ($data['unique'] !== null)
                @include('tenant.reports._tile', ['label' => __('Unique visitors'), 'value' => number_format($data['unique']), 'definition' => __('Different browsers that opened your pages in the period (browsers that ask not to be tracked are not counted).')])
            @else
                @include('tenant.reports._tile', ['label' => __('Visitor-days'), 'value' => number_format($data['visitorDays']), 'definition' => __('Unique visitors added up day by day. Visitors are only kept 90 days, so older periods cannot be de-duplicated.')])
            @endif
            @include('tenant.reports._tile', ['label' => __('Portal sessions'), 'value' => number_format($data['sessions']), 'definition' => __('Browsing sessions on your pages; a session ends after 30 minutes without activity. Not a verified visit.')])
            @include('tenant.reports._tile', ['label' => __('Menu views'), 'value' => number_format($data['menuViews'])])
            @include('tenant.reports._tile', ['label' => __('Category views'), 'value' => number_format($data['categoryViews']), 'definition' => __('Taps on a menu category (counted since Phase 11).')])
            @include('tenant.reports._tile', ['label' => __('Item views'), 'value' => number_format($data['itemViews'])])
        </div>

        <h2 class="h3">{{ __('Offers') }}@if ($filters->campaignId) <span class="small text-secondary fw-normal">· {{ __('selected offer only') }}</span>@endif</h2>
        <div class="row row-cards row-deck mb-3">
            @include('tenant.reports._tile', ['label' => __('Offer impressions'), 'value' => number_format($data['impressions']), 'definition' => __('Times an offer was shown in a list or banner (counted since Phase 11).')])
            @include('tenant.reports._tile', ['label' => __('Offer views'), 'value' => number_format($data['offerViews'])])
            @include('tenant.reports._tile', ['label' => __('Vouchers claimed'), 'value' => number_format($data['claimed'])])
            @include('tenant.reports._tile', ['label' => __('Vouchers redeemed'), 'value' => number_format($data['redeemed']),
                'hint' => $data['claimed'] > 0 ? __(':redeemed of :claimed claimed in the period (:rate)', ['redeemed' => number_format($data['redeemed']), 'claimed' => number_format($data['claimed']), 'rate' => \App\Services\Analytics\ReportTables::percent($data['redeemed'], $data['claimed'])]) : null,
                'definition' => __('Vouchers used at the till, without reversed redemptions. A voucher claimed in one period can be redeemed in the next.')])
            @include('tenant.reports._tile', ['label' => __('Vouchers expired'), 'value' => number_format($data['expired'])])
            @include('tenant.reports._tile', ['label' => __('Discounts given'), 'value' => \App\Support\Money::format($data['discounts']), 'definition' => __('Voucher discounts recorded at the till (reversed redemptions excluded).')])
        </div>

        <h2 class="h3">{{ __('Customers and feedback') }}</h2>
        <div class="row row-cards row-deck mb-3">
            @include('tenant.reports._tile', ['label' => __('New verified customers'), 'value' => number_format($data['newCustomers'])])
            @include('tenant.reports._tile', ['label' => __('Verified visits'), 'value' => number_format($data['visits']), 'definition' => __('Visits recorded by staff with a receipt (reversed visits excluded). Scans are never visits.')])
            @include('tenant.reports._tile', ['label' => __('Repeat verified customers'), 'value' => number_format($data['repeat']['repeat']),
                'hint' => __(':repeat of :customers customers with a verified visit (:rate)', ['repeat' => number_format($data['repeat']['repeat']), 'customers' => number_format($data['repeat']['customers']), 'rate' => \App\Services\Analytics\ReportTables::percent($data['repeat']['repeat'], $data['repeat']['customers'])]),
                'definition' => __('Customers with at least two verified visits in the period.')])
            @include('tenant.reports._tile', ['label' => __('Verified purchase value'), 'value' => \App\Support\Money::format($data['purchase']), 'definition' => __('Purchase amounts staff entered for verified visits (each receipt once). Not your total sales.')])
            @include('tenant.reports._tile', ['label' => __('Feedback received'), 'value' => number_format($data['feedback']), 'hint' => $data['rating'] !== null ? __('Average :rating of 5', ['rating' => $data['rating']]) : null])
        </div>

        <div class="card mb-3">
            <div class="card-body">
                @include('tenant.reports._chart', ['series' => array_map(fn ($d) => (int) round((float) $d['qr.scans']), $data['series']), 'label' => __('QR scans per day')])
            </div>
        </div>

        @if ($loyalty !== [])
            <div class="card mb-3">
                <div class="card-header"><h2 class="card-title">{{ __('Loyalty') }}</h2></div>
                <div class="table-responsive">
                    <table class="table card-table table-vcenter">
                        <thead><tr><th>{{ __('Unit') }}</th><th class="text-end">{{ __('Earned') }}</th><th class="text-end">{{ __('Redeemed') }}</th><th class="text-end">{{ __('Expired') }}</th><th class="text-end">{{ __('Outstanding') }}</th></tr></thead>
                        <tbody>
                            @foreach ($loyalty as $unit => $row)
                                <tr><td>{{ $unit === 'stamps' ? __('Stamps') : __('Points') }}</td><td class="text-end">{{ number_format($row['earned']) }}</td><td class="text-end">{{ number_format($row['redeemed']) }}</td><td class="text-end">{{ number_format($row['expired']) }}</td><td class="text-end">{{ $row['outstanding'] === null ? '—' : number_format($row['outstanding']) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="card-footer small text-secondary">{{ __('Redeemed = spent on rewards minus units refunded. Outstanding is shown for the whole restaurant only.') }}</div>
            </div>
        @endif

        {{-- Report tables and exports. --}}
        <div class="card">
            <div class="card-header">
                <ul class="nav nav-tabs card-header-tabs flex-wrap" aria-label="{{ __('Reports') }}">
                    @foreach ($reports as $key)
                        <li class="nav-item"><button type="button" class="nav-link @if ($reportKey === $key) active @endif" wire:click="$set('report', '{{ $key }}')" aria-pressed="{{ $reportKey === $key ? 'true' : 'false' }}">{{ \App\Services\Analytics\ReportTables::label($key) }}</button></li>
                    @endforeach
                </ul>
            </div>
            <div class="card-body border-bottom d-flex flex-wrap gap-2 align-items-center">
                @if ($canExport)
                    <form method="post" action="{{ route('tenant.reports.export', $tenant) }}" class="d-flex flex-wrap gap-2 align-items-center">
                        @csrf
                        <input type="hidden" name="report" value="{{ $reportKey }}">
                        <input type="hidden" name="from" value="{{ $filters->from }}">
                        <input type="hidden" name="to" value="{{ $filters->to }}">
                        @foreach ($branches !== [] ? $branches : ($branch !== '' ? [$branch] : []) as $b)<input type="hidden" name="branches[]" value="{{ $b }}">@endforeach
                        <input type="hidden" name="campaign" value="{{ $campaign }}">
                        <span class="small text-secondary">{{ __('Export') }}:</span>
                        <button type="submit" name="format" value="csv" class="btn btn-sm btn-outline-secondary"><i class="ti ti-file-type-csv me-1" aria-hidden="true"></i>CSV</button>
                        <button type="submit" name="format" value="xlsx" class="btn btn-sm btn-outline-secondary"><i class="ti ti-file-spreadsheet me-1" aria-hidden="true"></i>Excel</button>
                        <button type="submit" name="format" value="pdf" class="btn btn-sm btn-outline-secondary"><i class="ti ti-file-type-pdf me-1" aria-hidden="true"></i>PDF</button>
                    </form>
                @elseif (! $exportFeature)
                    <span class="small text-secondary">{{ __('Exports are included in the Business and Premium plans.') }}</span>
                @endif
                @if ($staffNote && $reportKey === 'staff')<span class="small text-secondary">{{ __('Loyalty adjustments and audited actions are shown to staff who see every branch.') }}</span>@endif
            </div>
            <div class="table-responsive" style="max-height: 32rem" tabindex="0" role="region" aria-label="{{ \App\Services\Analytics\ReportTables::label($reportKey) }}">
                <table class="table table-sm card-table table-vcenter">
                    <thead class="sticky-top bg-surface"><tr>@foreach ($table['headings'] as $i => $heading)<th @class(['text-end' => $i > 0])>{{ $heading }}</th>@endforeach</tr></thead>
                    <tbody>
                        @forelse (array_slice($table['rows'], 0, 200) as $row)
                            <tr>@foreach ($row as $i => $cell)<td @class(['text-end' => $i > 0, 'text-nowrap' => $i === 0])>{{ $cell }}</td>@endforeach</tr>
                        @empty
                            <tr><td colspan="{{ count($table['headings']) }}" class="text-center text-secondary py-4">{{ __('Nothing in this period yet.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if (count($table['rows']) > 200)<div class="card-footer small text-secondary">{{ __('Showing the first 200 of :count rows. Export for the full list.', ['count' => number_format(count($table['rows']))]) }}</div>@endif
        </div>

        @if ($recentExports->isNotEmpty())
            <div class="card mt-3">
                <div class="card-header"><h2 class="card-title">{{ __('Your exports (last 24 hours)') }}</h2></div>
                <div class="list-group list-group-flush">
                    @foreach ($recentExports as $export)
                        <div class="list-group-item d-flex align-items-center gap-2">
                            <span class="me-auto">{{ \App\Services\Analytics\ReportTables::label($export->report) }} · {{ $export->format->label() }} · {{ number_format((int) $export->row_count) }} {{ __('rows') }}</span>
                            @if ($export->downloadable())
                                <a href="{{ route('tenant.reports.exports.download', [$tenant, $export]) }}" class="btn btn-sm btn-primary">{{ __('Download') }}</a>
                            @else
                                <span class="badge bg-secondary-lt">{{ __(ucfirst($export->status->value)) }}</span>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    @endif
</div>
