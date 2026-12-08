<div class="row row-cards">
    <div class="col-lg-7">
        <form wire:submit="save" class="card" novalidate>
            <div class="card-header">
                <h2 class="card-title">{{ $existing ? __('Edit QR code') : __('New QR code') }}</h2>
            </div>
            <div class="card-body">
                @if ($existing)
                    <div class="mb-3">
                        <div class="form-label">{{ __('Opens') }}</div>
                        <div>
                            <span class="badge bg-blue-lt">{{ $existing->type->label() }}</span>
                            {{ $existing->campaign?->name }}{{ $existing->branch?->name }}@if ($existing->table) · {{ __('Table :number', ['number' => $existing->table->table_number]) }}@endif
                        </div>
                        <div class="form-hint">{{ __('Where a printed code leads cannot change. To point somewhere else, deactivate this code and create a new one.') }}</div>
                    </div>
                @else
                    <fieldset class="mb-3">
                        <legend class="form-label">{{ __('What should the code open?') }}</legend>
                        <div class="form-selectgroup form-selectgroup-boxes d-flex flex-column flex-sm-row gap-2">
                            @foreach ($types as $option)
                                <label class="form-selectgroup-item flex-fill">
                                    @php($unavailable = ! $option->isEnabled() || ($option === \App\Enums\Qr\QrCodeType::Campaign && $campaigns->isEmpty()) || ($option === \App\Enums\Qr\QrCodeType::Loyalty && ! $loyaltyAllowed))
                                    <input type="radio" wire:model.live="type" value="{{ $option->value }}" class="form-selectgroup-input" @disabled($unavailable)>
                                    <span class="form-selectgroup-label d-flex flex-column p-2 text-start">
                                        <span class="fw-medium">{{ $option->label() }}</span>
                                        @if (! $option->isEnabled())<span class="small text-secondary">{{ __('Coming later') }}</span>
                                        @elseif ($unavailable && $option === \App\Enums\Qr\QrCodeType::Loyalty)<span class="small text-secondary">{{ __('Not in your plan') }}</span>
                                        @elseif ($unavailable)<span class="small text-secondary">{{ __('No offers yet') }}</span>@endif
                                    </span>
                                </label>
                            @endforeach
                        </div>
                        @error('type')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        <div class="form-hint">
                            @switch($type)
                                @case('restaurant') {{ __('Opens your restaurant page; customers choose a branch if you have several.') }} @break
                                @case('branch') {{ __('Opens the menus offered at this branch, with its prices.') }} @break
                                @case('campaign') {{ __('Opens the offer while it runs; before and after, it opens your menu.') }} @break
                                @case('loyalty') {{ __('Opens your loyalty page, where customers join, see their points or stamps and claim rewards.') }} @break
                                @default {{ __('For a table: opens the branch menus and records scans per table.') }}
                            @endswitch
                        </div>
                    </fieldset>

                    @if ($type === 'campaign')
                        <div class="mb-3">
                            <label class="form-label required" for="qr-campaign">{{ __('Offer') }}</label>
                            <select id="qr-campaign" wire:model.live="campaign" class="form-select @error('campaign') is-invalid @enderror">
                                <option value="">{{ __('Choose…') }}</option>
                                @foreach ($campaigns as $option)
                                    <option value="{{ $option->public_id }}">{{ $option->name }} · {{ $option->status->label() }}</option>
                                @endforeach
                            </select>
                            @error('campaign')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    @endif

                    @if (in_array($type, ['branch', 'table'], true))
                        <div class="row g-2 mb-3">
                            <div class="col-sm-6">
                                <label class="form-label required" for="qr-branch">{{ __('Branch') }}</label>
                                <select id="qr-branch" wire:model.live="branch" class="form-select @error('branch') is-invalid @enderror">
                                    <option value="">{{ __('Choose…') }}</option>
                                    @foreach ($branches as $option)
                                        <option value="{{ $option->public_id }}">{{ $option->name }}</option>
                                    @endforeach
                                </select>
                                @error('branch')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            @if ($type === 'table')
                                <div class="col-sm-6">
                                    <label class="form-label required" for="qr-table">{{ __('Table') }}</label>
                                    <select id="qr-table" wire:model.live="table" class="form-select @error('table') is-invalid @enderror" @disabled($tables->isEmpty())>
                                        <option value="">{{ $tables->isEmpty() ? __('No active tables') : __('Choose…') }}</option>
                                        @foreach ($tables as $option)
                                            <option value="{{ $option->public_id }}">{{ $option->table_number }}@if ($option->name) · {{ $option->name }}@endif</option>
                                        @endforeach
                                    </select>
                                    @error('table')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                            @endif
                        </div>
                    @endif
                @endif

                <div class="mb-3">
                    <label class="form-label" for="qr-name">{{ __('Name') }}</label>
                    <input id="qr-name" wire:model.blur="name" class="form-control @error('name') is-invalid @enderror" maxlength="80" placeholder="{{ __('Filled in for you if empty') }}">
                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-hint">{{ __('Only staff see the name.') }}</div>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-sm-4">
                        <label class="form-label" for="qr-colour">{{ __('Colour') }}</label>
                        <input id="qr-colour" type="color" wire:model.live.debounce.300ms="foreground" class="form-control form-control-color w-100 @error('design.foreground') is-invalid @enderror">
                        @error('design.foreground')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-sm-8">
                        <label class="form-label" for="qr-label">{{ __('Printed label') }}</label>
                        <input id="qr-label" wire:model.live.debounce.400ms="label" class="form-control @error('design.label') is-invalid @enderror" maxlength="40" placeholder="{{ __('Table number or branch name') }}">
                        @error('design.label')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <label class="form-check form-switch">
                    <input type="checkbox" wire:model.live="logo" class="form-check-input">
                    <span class="form-check-label">{{ __('Show the restaurant logo in the middle') }}</span>
                </label>
                <label class="form-check form-switch">
                    <input type="checkbox" wire:model.live="caption" class="form-check-input">
                    <span class="form-check-label">{{ __('Print "Scan for the menu" in English and Swahili') }}</span>
                </label>
            </div>
            <div class="card-footer d-flex gap-2">
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">{{ $existing ? __('Save') : __('Create QR code') }}</button>
                <a href="{{ route('tenant.qr-codes.index', app(\App\Support\TenantContext::class)->tenant()) }}" class="btn btn-link">{{ __('Cancel') }}</a>
            </div>
        </form>
    </div>
    <div class="col-lg-5">
        <div class="card">
            <div class="card-header"><h2 class="card-title">{{ __('Preview') }}</h2></div>
            <div class="card-body text-center">
                @if ($preview)
                    <div class="qr-preview mx-auto bg-white p-2 rounded border" style="max-width: 18rem" aria-hidden="true">{!! $preview !!}</div>
                    <style>.qr-preview svg { display: block; width: 100%; height: auto; }</style>
                @else
                    <p class="text-secondary">{{ __('Fix the highlighted fields to see the preview.') }}</p>
                @endif
                <p class="form-hint mt-2">
                    {{ $existing ? __('The pattern never changes, so printed copies keep working.') : __('The final code gets its own permanent address when you save it.') }}
                </p>
            </div>
        </div>
    </div>
</div>
