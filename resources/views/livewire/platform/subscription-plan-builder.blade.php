<form wire:submit="save" novalidate>
    <fieldset @disabled(! $canManage)>
    <div class="row row-cards">
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h2 class="card-title">{{ __('Plan') }}</h2></div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label required" for="plan-code">{{ __('Code') }}</label>
                        <input id="plan-code" wire:model="code" class="form-control @error('code') is-invalid @enderror" @disabled($planId !== null) maxlength="50">
                        <div class="form-hint">{{ __('Permanent identifier, e.g. business. Cannot be changed later.') }}</div>
                        @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label required" for="plan-name">{{ __('Name') }}</label>
                        <input id="plan-name" wire:model="name" class="form-control @error('name') is-invalid @enderror" maxlength="100">
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="plan-description">{{ __('Description') }}</label>
                        <textarea id="plan-description" wire:model="description" class="form-control @error('description') is-invalid @enderror" rows="2" maxlength="255"></textarea>
                        @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="row g-2">
                        <div class="col-md-6 mb-3">
                            <label class="form-label required" for="plan-price">{{ __('Monthly price (:currency)', ['currency' => config('billing.currency')]) }}</label>
                            <input id="plan-price" type="number" step="0.01" min="0" wire:model="monthlyPrice" class="form-control @error('monthlyPrice') is-invalid @enderror">
                            @error('monthlyPrice')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label required" for="plan-trial">{{ __('Trial days') }}</label>
                            <input id="plan-trial" type="number" min="0" max="90" wire:model="trialDays" class="form-control @error('trialDays') is-invalid @enderror">
                            @error('trialDays')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label required" for="plan-status">{{ __('Status') }}</label>
                            <select id="plan-status" wire:model="status" class="form-select @error('status') is-invalid @enderror">
                                @foreach ($statuses as $s)<option value="{{ $s->value }}">{{ $s->label() }}</option>@endforeach
                            </select>
                            @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label required" for="plan-sort">{{ __('Display order') }}</label>
                            <input id="plan-sort" type="number" min="0" wire:model="sortOrder" class="form-control @error('sortOrder') is-invalid @enderror">
                            @error('sortOrder')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                    <label class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" wire:model="isPublic">
                        <span class="form-check-label">{{ __('Offered to restaurants (pricing page, registration and plan choice)') }}</span>
                    </label>
                    <p class="text-secondary small mb-0">{{ __('Price changes apply to future invoices only. Issued invoices never change.') }}</p>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header"><h2 class="card-title">{{ __('Features and limits') }}</h2></div>
                <div class="card-body">
                    @if ($subscribers > 0)
                        <div class="alert alert-warning">{{ trans_choice('{1} Feature and limit changes apply immediately to the :count restaurant on this plan.|[2,*] Feature and limit changes apply immediately to the :count restaurants on this plan.', $subscribers, ['count' => $subscribers]) }}</div>
                    @endif
                    <div class="table-responsive">
                        <table class="table table-vcenter">
                            <thead><tr><th>{{ __('Feature') }}</th><th class="w-25">{{ __('Value') }}</th></tr></thead>
                            <tbody>
                                @foreach ($catalog as $feature)
                                    @php $key = \App\Livewire\Platform\SubscriptionPlanBuilder::fieldKey($feature->code); @endphp
                                    <tr wire:key="f-{{ $feature->code }}">
                                        <td><label for="f-{{ $feature->code }}">{{ __($feature->name) }}</label><div class="small text-secondary"><code>{{ $feature->code }}</code></div></td>
                                        <td>
                                            @if ($feature->isLimit())
                                                <input id="f-{{ $feature->code }}" type="number" min="0" wire:model="limits.{{ $key }}" class="form-control form-control-sm @error('limits.'.$key) is-invalid @enderror" placeholder="{{ __('Unlimited') }}">
                                                @error('limits.'.$key)<div class="invalid-feedback">{{ $message }}</div>@enderror
                                            @else
                                                <label class="form-check form-switch mb-0">
                                                    <input id="f-{{ $feature->code }}" class="form-check-input" type="checkbox" wire:model="toggles.{{ $key }}">
                                                    <span class="form-check-label">{{ __('Included') }}</span>
                                                </label>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="text-secondary small mb-0">{{ __('Leave a limit empty for unlimited. 0 means none.') }}</p>
                </div>
                @if ($canManage)
                    <div class="card-footer text-end"><button type="submit" class="btn btn-primary" wire:loading.attr="disabled">{{ __('Save plan') }}</button></div>
                @endif
            </div>
        </div>
    </div>
    </fieldset>
</form>
