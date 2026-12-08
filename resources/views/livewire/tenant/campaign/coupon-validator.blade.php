<div class="card">
    <div class="card-header"><h2 class="card-title">{{ __('Check a voucher') }}</h2></div>
    <div class="card-body">
        @if ($branches->isEmpty())
            <p class="text-secondary mb-0">{{ __('You cannot check vouchers at any active branch.') }}</p>
        @else
            <form wire:submit="validateCode" class="row g-2 align-items-end mb-3" novalidate>
                <div class="col-sm-4">
                    <label class="form-label" for="v-branch">{{ __('Branch') }}</label>
                    <select id="v-branch" wire:model.live="branch" class="form-select @error('branch') is-invalid @enderror">
                        @foreach ($branches as $option)<option value="{{ $option->public_id }}">{{ $option->name }}</option>@endforeach
                    </select>
                    @error('branch')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-sm-5">
                    <label class="form-label" for="v-code">{{ __('Voucher code') }}</label>
                    <input id="v-code" wire:model="code" class="form-control font-monospace text-uppercase @error('code') is-invalid @enderror" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="16" placeholder="XXXXX-XXXXX">
                    @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-sm-3">
                    <button type="submit" class="btn btn-primary w-100" wire:loading.attr="disabled">{{ __('Check') }}</button>
                </div>
            </form>

            @if ($result)
                <div class="alert alert-success" role="status">
                    <div class="fw-bold">{{ $result['replayed'] ? __('Already redeemed by this request.') : __('Voucher redeemed.') }}</div>
                    {{ __('Receipt :receipt: purchase :purchase, discount :discount, customer pays :pay.', ['receipt' => $result['receipt'], 'purchase' => $result['purchase'], 'discount' => $result['discount'], 'pay' => $result['to_pay']]) }}
                    <div class="mt-2"><button type="button" wire:click="startOver" class="btn btn-sm btn-success">{{ __('Next voucher') }}</button></div>
                </div>
            @endif

            @if ($check)
                <div class="border rounded p-3 {{ $check['usable'] ? 'border-success' : 'border-danger' }}">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <span class="font-monospace">{{ $check['masked'] }}</span>
                        <span class="badge {{ $check['badge'] }}">{{ $check['status'] }}</span>
                        <span class="ms-auto small text-secondary">{{ __('Valid until :date', ['date' => $check['expires']]) }}</span>
                    </div>
                    <div class="fw-bold">{{ $check['title'] }}</div>
                    <div class="h3 mb-1">{{ $check['reward'] }}</div>
                    @if ($check['schedule'])<div class="small text-secondary">{{ __('Only on: :times', ['times' => $check['schedule']]) }}</div>@endif
                    @foreach ($check['conditions'] as $condition)<div class="small text-secondary">{{ $condition }}</div>@endforeach

                    @if (! $check['usable'])
                        <div class="alert alert-danger mt-3 mb-0" role="alert">{{ $check['message'] }}</div>
                    @elseif (! $canRedeem)
                        <div class="alert alert-info mt-3 mb-0" role="status">{{ __('This voucher can be used. Ask a cashier or manager to redeem it with the receipt.') }}</div>
                    @else
                        <form wire:submit="redeem" class="mt-3" novalidate>
                            <div class="row g-2">
                                <div class="col-sm-6">
                                    <label class="form-label required" for="v-receipt">{{ __('Receipt number') }}</label>
                                    <input id="v-receipt" wire:model="receipt" class="form-control @error('receipt') is-invalid @enderror" maxlength="40" autocomplete="off">
                                    @error('receipt')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-sm-6">
                                    <label class="form-label required" for="v-amount">{{ __('Purchase amount (before discount)') }}</label>
                                    <input id="v-amount" wire:model="amount" inputmode="decimal" class="form-control @error('amount') is-invalid @enderror" autocomplete="off">
                                    @error('amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    @if ($check['min_spend'])<div class="form-hint">{{ __('Minimum spend :amount', ['amount' => $check['min_spend']]) }}</div>@endif
                                </div>
                            </div>
                            @if ($check['items_required'])
                                <fieldset class="mt-3">
                                    <legend class="form-label required">{{ __('Qualifying items on the receipt') }}</legend>
                                    @foreach ($check['items'] as $item)
                                        <div class="d-flex align-items-center gap-2 mb-1" wire:key="q-{{ $item['public_id'] }}">
                                            <label class="me-auto" for="q-{{ $item['public_id'] }}">{{ $item['name'] }} <span class="small text-secondary">· {{ $item['price'] }}</span></label>
                                            <input id="q-{{ $item['public_id'] }}" type="number" min="0" max="99" wire:model="quantities.{{ $item['public_id'] }}" class="form-control form-control-sm" style="width: 5rem" placeholder="0">
                                        </div>
                                    @endforeach
                                    @if ($check['min_quantity'])<div class="form-hint">{{ trans_choice('Buy at least :count eligible item|Buy at least :count eligible items', $check['min_quantity']) }}</div>@endif
                                    @error('items')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                </fieldset>
                            @endif
                            @error('redeem')<div class="alert alert-danger mt-3 mb-0">{{ $message }}</div>@enderror
                            <div class="d-flex gap-2 mt-3">
                                <button type="submit" class="btn btn-success" wire:loading.attr="disabled">{{ __('Redeem') }}</button>
                                <button type="button" wire:click="startOver" class="btn btn-ghost-secondary">{{ __('Cancel') }}</button>
                            </div>
                            <div class="form-hint mt-2">{{ __('Check the receipt first. The discount is calculated by MezaPlus; a voucher can be used only once.') }}</div>
                        </form>
                    @endif
                </div>
            @endif
        @endif
    </div>
</div>
