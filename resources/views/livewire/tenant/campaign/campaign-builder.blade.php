<form wire:submit="save" novalidate>
    @if ($locked)
        <div class="alert alert-info" role="status">{{ __('Vouchers have been claimed for this offer. The reward, conditions, branches, items, times and voucher validity are fixed; you can still change the texts, the end date and raise the quota.') }}</div>
    @endif
    @if ($reviewWord)
        <div class="alert alert-danger" role="alert">{{ __('Offers cannot ask for reviews or ratings (found “:word”). Rewards for reviews are not allowed; the offer cannot be published with this wording.', ['word' => $reviewWord]) }}</div>
    @endif

    <div class="row row-cards">
        <div class="col-lg-8">
            <div class="card mb-3">
                <div class="card-header"><h2 class="card-title">{{ __('Offer') }}</h2></div>
                <div class="card-body">
                    <fieldset class="mb-3">
                        <legend class="form-label">{{ __('Kind of offer') }}</legend>
                        <div class="row g-2">
                            @foreach ($offerTypes as $option)
                                <div class="col-sm-6 col-xl-4">
                                    <label class="form-selectgroup-item w-100 h-100">
                                        <input type="radio" wire:model.live="offer_type" value="{{ $option->value }}" class="form-selectgroup-input" @disabled(! $option->isEnabled() || $locked)>
                                        <span class="form-selectgroup-label d-flex flex-column p-2 text-start h-100">
                                            <span class="fw-medium">{{ $option->label() }}</span>
                                            <span class="small text-secondary">{{ $option->hint() }}</span>
                                        </span>
                                    </label>
                                </div>
                            @endforeach
                        </div>
                        @error('offer_type')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </fieldset>

                    <fieldset class="mb-3">
                        <legend class="form-label">{{ __('Who can claim it') }}</legend>
                        <div class="form-selectgroup">
                            @foreach ($audiences as $option)
                                <label class="form-selectgroup-item">
                                    <input type="radio" wire:model.live="audience" value="{{ $option->value }}" class="form-selectgroup-input" @disabled($locked || ($option->value === 'anyone' && ($personal || $per_customer_limit !== '')))>
                                    <span class="form-selectgroup-label">{{ $option->label() }}</span>
                                </label>
                            @endforeach
                        </div>
                        @error('audience')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        <div class="form-hint">
                            @if ($personal)
                                {{ __('Personal offers are only for verified customers, and only shown to those who allow personal offers.') }}
                            @else
                                {{ __('Verified customers confirmed their phone or email with a code. Anyone else sees the offer and is asked to sign in first.') }}
                            @endif
                        </div>
                    </fieldset>

                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label required" for="c-title">{{ __('Title customers see') }}</label>
                            <input id="c-title" wire:model.live.debounce.500ms="title" class="form-control @error('title') is-invalid @enderror" maxlength="120" placeholder="{{ __('e.g. 20% off lunch') }}">
                            @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label required" for="c-name">{{ __('Internal name') }}</label>
                            <input id="c-name" wire:model.blur="name" class="form-control @error('name') is-invalid @enderror" maxlength="80">
                            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            <div class="form-hint">{{ __('Only staff see the name.') }}</div>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="c-description">{{ __('Description') }}</label>
                        <textarea id="c-description" wire:model.live.debounce.500ms="description" rows="3" class="form-control @error('description') is-invalid @enderror" maxlength="1000"></textarea>
                        @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div>
                        <label class="form-label" for="c-terms">{{ __('Terms') }}</label>
                        <textarea id="c-terms" wire:model.live.debounce.500ms="terms" rows="3" class="form-control @error('terms') is-invalid @enderror" maxlength="2000" placeholder="{{ __('e.g. One voucher per bill. Not valid with other offers.') }}"></textarea>
                        @error('terms')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header"><h2 class="card-title">{{ __('Reward and conditions') }}</h2></div>
                <div class="card-body">
                    <fieldset class="mb-3" @disabled($locked)>
                        <legend class="form-label">{{ __('Reward') }}</legend>
                        <div class="form-selectgroup">
                            @foreach ($rewardTypes as $option)
                                <label class="form-selectgroup-item">
                                    <input type="radio" wire:model.live="reward_type" value="{{ $option->value }}" class="form-selectgroup-input">
                                    <span class="form-selectgroup-label">{{ $option->label() }}</span>
                                </label>
                            @endforeach
                        </div>
                        @error('reward_type')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </fieldset>

                    <div class="row g-2 mb-3">
                        @if ($reward_type === 'percentage')
                            <div class="col-sm-6">
                                <label class="form-label required" for="c-discount">{{ __('Percentage') }}</label>
                                <div class="input-group">
                                    <input id="c-discount" wire:model.blur="discount_value" inputmode="decimal" class="form-control @error('discount_value') is-invalid @enderror" @disabled($locked)>
                                    <span class="input-group-text">%</span>
                                </div>
                                @error('discount_value')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label" for="c-max">{{ __('Largest discount') }}</label>
                                <input id="c-max" wire:model.blur="max_discount_amount" inputmode="decimal" class="form-control @error('max_discount_amount') is-invalid @enderror" placeholder="{{ __('No limit') }}" @disabled($locked)>
                                @error('max_discount_amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        @elseif ($reward_type === 'fixed')
                            <div class="col-sm-6">
                                <label class="form-label required" for="c-discount">{{ __('Amount off') }}</label>
                                <input id="c-discount" wire:model.blur="discount_value" inputmode="decimal" class="form-control @error('discount_value') is-invalid @enderror" @disabled($locked)>
                                @error('discount_value')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                <div class="form-hint">{{ __('Never more than the purchase.') }}</div>
                            </div>
                        @elseif ($reward_type === 'free_item')
                            <div class="col-sm-8">
                                <label class="form-label required" for="c-reward-item">{{ __('Free item') }}</label>
                                <select id="c-reward-item" wire:model.live="reward_item" class="form-select @error('reward_item') is-invalid @enderror" @disabled($locked)>
                                    <option value="">{{ __('Choose…') }}</option>
                                    @foreach ($itemOptions as $option)
                                        <option value="{{ $option->public_id }}">{{ $option->name }}</option>
                                    @endforeach
                                </select>
                                @error('reward_item')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                <div class="form-hint">{{ __('Search the item list below if it is not here.') }}</div>
                            </div>
                        @else
                            <div class="col-12 form-hint">{{ __('The cheapest eligible item is free when two or more are bought. Choose the items or categories below.') }}</div>
                        @endif
                    </div>

                    <div class="row g-2">
                        <div class="col-sm-6">
                            <label class="form-label {{ $offer_type === 'spending' ? 'required' : '' }}" for="c-min-spend">{{ __('Minimum spend') }}</label>
                            <input id="c-min-spend" wire:model.blur="min_spend" inputmode="decimal" class="form-control @error('min_spend') is-invalid @enderror" placeholder="{{ __('None') }}" @disabled($locked)>
                            @error('min_spend')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" for="c-min-qty">{{ __('Minimum number of eligible items') }}</label>
                            <input id="c-min-qty" wire:model.blur="min_eligible_quantity" inputmode="numeric" class="form-control @error('min_eligible_quantity') is-invalid @enderror" placeholder="{{ __('None') }}" @disabled($locked)>
                            @error('min_eligible_quantity')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header"><h2 class="card-title">{{ __('Eligible items') }}</h2></div>
                <div class="card-body">
                    <p class="form-hint mt-0">{{ __('Leave empty for a discount on the whole purchase. When you choose items or categories, the cashier ticks the ones on the receipt and the discount applies to them.') }}</p>
                    @error('items')<div class="alert alert-danger py-2">{{ $message }}</div>@enderror
                    @error('categories')<div class="alert alert-danger py-2">{{ $message }}</div>@enderror
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="form-label">{{ __('Categories') }}</div>
                            <div class="border rounded p-2 overflow-auto" style="max-height: 16rem">
                                @forelse ($categoryOptions as $option)
                                    <label class="form-check mb-1">
                                        <input type="checkbox" wire:model="categories" value="{{ $option->public_id }}" class="form-check-input" @disabled($locked)>
                                        <span class="form-check-label">{{ $option->name }} <span class="small text-secondary">· {{ $option->menu_name }}</span></span>
                                    </label>
                                @empty
                                    <span class="small text-secondary">{{ __('No categories yet.') }}</span>
                                @endforelse
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="c-item-search">{{ __('Items') }}</label>
                            <input id="c-item-search" wire:model.live.debounce.300ms="itemSearch" class="form-control form-control-sm mb-2" placeholder="{{ __('Search items') }}" maxlength="60">
                            <div class="border rounded p-2 overflow-auto" style="max-height: 13rem">
                                @forelse ($itemOptions as $option)
                                    <label class="form-check mb-1" wire:key="item-{{ $option->public_id }}">
                                        <input type="checkbox" wire:model="items" value="{{ $option->public_id }}" class="form-check-input" @disabled($locked)>
                                        <span class="form-check-label">{{ $option->name }}</span>
                                    </label>
                                @empty
                                    <span class="small text-secondary">{{ __('No items found.') }}</span>
                                @endforelse
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card mb-3">
                <div class="card-header"><h2 class="card-title">{{ __('When and where') }}</h2></div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label" for="c-start">{{ __('Starts') }}</label>
                        <input id="c-start" type="datetime-local" wire:model.blur="starts_at" class="form-control @error('starts_at') is-invalid @enderror" @disabled($locked || in_array($status, ['active', 'paused'], true))>
                        @error('starts_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-hint">{{ __('Empty: when you publish.') }} {{ __('Times are in :zone.', ['zone' => $timezone]) }}</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label required" for="c-end">{{ __('Ends') }}</label>
                        <input id="c-end" type="datetime-local" wire:model.blur="ends_at" class="form-control @error('ends_at') is-invalid @enderror">
                        @error('ends_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <fieldset class="mb-3">
                        <legend class="form-label {{ $offer_type === 'happy_hour' ? 'required' : '' }}">{{ __('Days and hours') }}</legend>
                        @foreach ($schedules as $index => $window)
                            <div class="d-flex gap-1 mb-1 align-items-center" wire:key="window-{{ $index }}">
                                <label class="visually-hidden" for="w-day-{{ $index }}">{{ __('Day') }}</label>
                                <select id="w-day-{{ $index }}" wire:model="schedules.{{ $index }}.day" class="form-select form-select-sm" @disabled($locked)>
                                    @foreach ($days as $number => $day)<option value="{{ $number }}">{{ $day }}</option>@endforeach
                                </select>
                                <label class="visually-hidden" for="w-start-{{ $index }}">{{ __('From') }}</label>
                                <input id="w-start-{{ $index }}" type="time" wire:model="schedules.{{ $index }}.starts_at" class="form-control form-control-sm" @disabled($locked)>
                                <label class="visually-hidden" for="w-end-{{ $index }}">{{ __('To') }}</label>
                                <input id="w-end-{{ $index }}" type="time" wire:model="schedules.{{ $index }}.ends_at" class="form-control form-control-sm" @disabled($locked)>
                                @unless ($locked)<button type="button" wire:click="removeWindow({{ $index }})" class="btn btn-sm btn-ghost-danger px-1" aria-label="{{ __('Remove') }}"><i class="ti ti-x" aria-hidden="true"></i></button>@endunless
                            </div>
                        @endforeach
                        @error('schedules')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        @unless ($locked)<button type="button" wire:click="addWindow" class="btn btn-sm btn-outline-secondary mt-1"><i class="ti ti-plus me-1" aria-hidden="true"></i>{{ __('Add a time window') }}</button>@endunless
                        <div class="form-hint">{{ __('None: valid all day. Vouchers can only be claimed and used inside these windows.') }}</div>
                    </fieldset>

                    <fieldset>
                        <legend class="form-label required">{{ __('Branches') }}</legend>
                        @foreach ($branchOptions as $option)
                            <label class="form-check">
                                <input type="checkbox" wire:model="branches" value="{{ $option->public_id }}" class="form-check-input" @disabled($locked)>
                                <span class="form-check-label">{{ $option->name }}</span>
                            </label>
                        @endforeach
                        @error('branches')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </fieldset>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header"><h2 class="card-title">{{ __('Limits') }}</h2></div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label required" for="c-quota">{{ __('Vouchers available') }}</label>
                        <input id="c-quota" wire:model.blur="max_claims" inputmode="numeric" class="form-control @error('max_claims') is-invalid @enderror">
                        @error('max_claims')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-hint">{{ __('The total for everyone. For offers open to anyone this is the real limit: anonymous customers cannot be told apart.') }}</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="c-per-customer">{{ __('Vouchers per customer') }}</label>
                        @if ($oncePerCustomer)
                            <input id="c-per-customer" class="form-control" value="1" disabled>
                            <div class="form-hint">{{ $offer_type === 'birthday' ? __('Birthday offers: one per customer per year.') : __('Welcome offers: one per customer.') }}</div>
                        @else
                            <input id="c-per-customer" wire:model.live.debounce.500ms="per_customer_limit" inputmode="numeric" class="form-control @error('per_customer_limit') is-invalid @enderror" placeholder="{{ __('No limit') }}" @disabled($locked)>
                            @error('per_customer_limit')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            <div class="form-hint">{{ __('Counted per verified customer on every phone and browser. Setting it makes the offer for verified customers only.') }}</div>
                        @endif
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="c-max-red">{{ __('Redemptions allowed') }}</label>
                        <input id="c-max-red" wire:model.blur="max_redemptions" inputmode="numeric" class="form-control @error('max_redemptions') is-invalid @enderror" placeholder="{{ __('Same as vouchers') }}">
                        @error('max_redemptions')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="c-validity">{{ __('Voucher valid for') }}</label>
                        <select id="c-validity" wire:model="voucher_validity_minutes" class="form-select @error('voucher_validity_minutes') is-invalid @enderror" @disabled($locked)>
                            @foreach ([60, 120, 240, 720, 1440, 2880, 10080, 43200] as $minutes)
                                <option value="{{ $minutes }}">{{ \App\Support\Campaign\OfferText::validity($minutes) }}</option>
                            @endforeach
                            @unless (in_array((int) $voucher_validity_minutes, [60, 120, 240, 720, 1440, 2880, 10080, 43200], true))
                                <option value="{{ $voucher_validity_minutes }}">{{ \App\Support\Campaign\OfferText::validity((int) $voucher_validity_minutes) }}</option>
                            @endunless
                        </select>
                        @error('voucher_validity_minutes')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-hint">{{ __('From claiming, and never after the offer ends.') }}</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="c-priority">{{ __('Priority') }}</label>
                        <input id="c-priority" wire:model.blur="priority" inputmode="numeric" class="form-control @error('priority') is-invalid @enderror">
                        @error('priority')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-hint">{{ __('0–100; higher shows first.') }}</div>
                    </div>
                    <label class="form-check form-switch">
                        <input type="checkbox" wire:model="is_stackable" class="form-check-input" @disabled($locked)>
                        <span class="form-check-label">{{ __('Can be combined with other vouchers on one receipt') }}</span>
                    </label>
                    @error('is_stackable')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    @error('locked')<div class="alert alert-danger mt-2 mb-0 py-2">{{ $message }}</div>@enderror
                    @error('status')<div class="alert alert-danger mt-2 mb-0 py-2">{{ $message }}</div>@enderror
                </div>
            </div>

            <button type="submit" class="btn btn-primary w-100" wire:loading.attr="disabled">{{ $campaignPublicId ? __('Save') : __('Save draft') }}</button>
        </div>
    </div>
</form>
