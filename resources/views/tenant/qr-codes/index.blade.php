@extends('layouts.tenant')
@section('title', __('QR codes'))
@section('content')
<div class="row row-cards">
    <div class="col-lg-9">
        <div class="card">
            <div class="card-header">
                <form method="GET" class="d-flex flex-wrap gap-2 w-100" role="search">
                    <label class="visually-hidden" for="search">{{ __('Search QR codes') }}</label>
                    <input id="search" name="search" value="{{ $filters['search'] }}" class="form-control w-auto flex-fill" placeholder="{{ __('Search by name') }}" maxlength="80">
                    <label class="visually-hidden" for="branch">{{ __('Branch') }}</label>
                    <select id="branch" name="branch" class="form-select w-auto">
                        <option value="">{{ __('All branches') }}</option>
                        @foreach ($branches as $option)
                            <option value="{{ $option->public_id }}" @selected($filters['branch'] === $option->public_id)>{{ $option->name }}</option>
                        @endforeach
                    </select>
                    <label class="visually-hidden" for="status">{{ __('Status') }}</label>
                    <select id="status" name="status" class="form-select w-auto">
                        <option value="">{{ __('Active and inactive') }}</option>
                        @foreach (\App\Enums\Qr\QrCodeStatus::cases() as $option)
                            <option value="{{ $option->value }}" @selected($filters['status'] === $option->value)>{{ $option->label() }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="btn btn-outline-secondary">{{ __('Search') }}</button>
                    @if ($canCreate)<a href="{{ route('tenant.qr-codes.create', $tenant) }}" class="btn btn-primary ms-auto">{{ __('New QR code') }}</a>@endif
                </form>
            </div>
            <div class="card-body border-bottom py-2 small text-secondary">
                {{ $limit === null ? __(':used active QR codes (no limit on your plan).', ['used' => $usage]) : __(':used of :limit active QR codes on your plan. Inactive codes do not count.', ['used' => $usage, 'limit' => $limit]) }}
            </div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead>
                        <tr>
                            <th>{{ __('QR code') }}</th>
                            <th>{{ __('Opens') }}</th>
                            <th class="text-end">{{ __('Scans (30 days)') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th class="w-1"><span class="visually-hidden">{{ __('Actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($codes as $code)
                            <tr>
                                <td>
                                    <div class="fw-medium">{{ $code->name }}</div>
                                    <div class="small text-secondary text-truncate" style="max-width: 11rem">{{ $code->url() }}</div>
                                </td>
                                <td class="small">
                                    <span class="badge bg-blue-lt">{{ $code->type->label() }}</span>
                                    @if ($code->campaign)<div class="text-secondary text-truncate mt-1" style="max-width: 11rem">{{ $code->campaign->name }}</div>@endif
                                    @if ($code->branch)<div class="text-secondary text-nowrap mt-1">{{ $code->branch->name }}@if ($code->table) · {{ $code->table->table_number }}@endif</div>@endif
                                </td>
                                <td class="text-end text-nowrap" title="{{ __(':count scans in total', ['count' => $code->scans_count]) }}">{{ $code->recent_scans_count }}</td>
                                <td><span class="badge {{ $code->status->badgeClass() }}">{{ $code->status->label() }}</span></td>
                                <td class="text-nowrap">
                                    @can('download', $code)
                                        <div class="dropdown d-inline">
                                            <button type="button" class="btn btn-sm btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false">{{ __('Download') }}</button>
                                            <div class="dropdown-menu dropdown-menu-end">
                                                <a class="dropdown-item" href="{{ route('tenant.qr-codes.download', ['tenant' => $tenant, 'qr' => $code, 'format' => 'pdf', 'paper' => 'a6']) }}">{{ __('PDF card (A6)') }}</a>
                                                <a class="dropdown-item" href="{{ route('tenant.qr-codes.download', ['tenant' => $tenant, 'qr' => $code, 'format' => 'pdf', 'paper' => 'a5']) }}">{{ __('PDF card (A5)') }}</a>
                                                <a class="dropdown-item" href="{{ route('tenant.qr-codes.download', ['tenant' => $tenant, 'qr' => $code, 'format' => 'svg']) }}">{{ __('SVG (for designers)') }}</a>
                                                @foreach (\App\Services\Qr\QRCodeExportService::PNG_SIZES as $size)
                                                    <a class="dropdown-item" href="{{ route('tenant.qr-codes.download', ['tenant' => $tenant, 'qr' => $code, 'format' => 'png', 'size' => $size]) }}">{{ __('PNG :size px', ['size' => $size]) }}</a>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endcan
                                    @can('update', $code)
                                        <a href="{{ route('tenant.qr-codes.edit', ['tenant' => $tenant, 'qr' => $code]) }}" class="btn btn-sm btn-ghost-primary">{{ __('Edit') }}</a>
                                    @endcan
                                    @can('deactivate', $code)
                                        <form method="POST" action="{{ route('tenant.qr-codes.status', ['tenant' => $tenant, 'qr' => $code]) }}" class="d-inline"
                                              @if ($code->isActive()) onsubmit="return confirm(@js(__('Deactivate this QR code? Printed copies will show a “not available” page.')))" @endif>
                                            @csrf @method('PATCH')
                                            <input type="hidden" name="active" value="{{ $code->isActive() ? 0 : 1 }}">
                                            <button type="submit" class="btn btn-sm {{ $code->isActive() ? 'btn-ghost-danger' : 'btn-ghost-success' }}">{{ $code->isActive() ? __('Deactivate') : __('Activate') }}</button>
                                        </form>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-secondary py-4">{{ __('No QR codes yet. Create one for each table, or one for the whole restaurant.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($codes->hasPages())<div class="card-footer">{{ $codes->links() }}</div>@endif
        </div>
    </div>
    <div class="col-lg-3">
        @if ($tableBranches->isNotEmpty())
            <div class="card mb-3">
                <div class="card-header"><h2 class="card-title">{{ __('Codes for every table') }}</h2></div>
                <div class="card-body">
                    <p class="small text-secondary">{{ __('Creates one code for each active table that does not have one yet, then download them six to a page.') }}</p>
                    @foreach ($tableBranches as $option)
                        <div class="d-flex flex-wrap align-items-center gap-2 py-2 border-top">
                            <span class="fw-medium me-auto">{{ $option->name }}</span>
                            <form method="POST" action="{{ route('tenant.qr-codes.tables', $tenant) }}">@csrf
                                <input type="hidden" name="branch" value="{{ $option->public_id }}">
                                <button type="submit" class="btn btn-sm btn-outline-primary">{{ __('Create') }}</button>
                            </form>
                            @can('downloadBranch', [\App\Models\Qr\QrCode::class, $option])
                                <a href="{{ route('tenant.qr-codes.sheet', ['tenant' => $tenant, 'branch' => $option]) }}" class="btn btn-sm btn-ghost-secondary">{{ __('Print sheet') }}</a>
                            @endcan
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
        <div class="card">
            <div class="card-body small text-secondary">
                <p>{{ __('Each code keeps the same address for ever: change menus, prices or opening hours and printed codes keep working.') }}</p>
                <p class="mb-0">{{ __('A scan shows interest, not a visit or a purchase.') }}</p>
            </div>
        </div>
    </div>
</div>
@endsection
