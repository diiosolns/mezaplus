<div class="card">
    <div class="card-header"><h2 class="card-title">{{ __('Record a visit') }}</h2></div>
    <div class="card-body">
        @if ($branches->isEmpty())
            <div class="alert alert-secondary mb-0" role="status">{{ __('You cannot record visits at any active branch.') }}</div>
        @else
            <div class="mb-3">
                <label class="form-label" for="v-branch">{{ __('Branch') }}</label>
                <select id="v-branch" wire:model.live="branch" class="form-select @error('branch') is-invalid @enderror">
                    @foreach ($branches as $option)<option value="{{ $option->public_id }}">{{ $option->name }}</option>@endforeach
                </select>
                @error('branch')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>

            @if ($result)
                <div class="alert alert-success" role="status">
                    <div class="fw-bold">{{ $result['replayed'] ? __('This visit was already recorded.') : __('Visit recorded.') }}</div>
                    {{ __(':name · receipt :receipt · :amount', ['name' => $result['name'], 'receipt' => $result['receipt'], 'amount' => $result['amount']]) }}<br>
                    {{ trans_choice(':count verified visit in total|:count verified visits in total', $result['visits']) }}
                    @if ($result['loyalty'] ?? null)<br><span class="fw-medium">{{ $result['loyalty'] }}</span>@endif
                </div>
                <button type="button" wire:click="startOver" class="btn btn-primary">{{ __('Next customer') }}</button>
            @elseif ($found === null)
                <form wire:submit="find">
                    <label class="form-label required" for="v-lookup">{{ $canSearch ? __('Visit code, phone or email') : __('Visit code') }}</label>
                    <div class="input-group">
                        <input id="v-lookup" wire:model="lookup" class="form-control font-monospace text-uppercase @error('lookup') is-invalid @enderror" autocomplete="off" maxlength="254" required>
                        <button type="submit" class="btn btn-primary">{{ __('Find') }}</button>
                    </div>
                    @error('lookup')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    <div class="form-hint">{{ __('The customer opens My account on the restaurant page and shows the 6-character visit code. Scans and page views never count as visits.') }}</div>
                </form>
            @else
                <div class="d-flex align-items-center gap-2 mb-3">
                    <span class="avatar"><i class="ti ti-user" aria-hidden="true"></i></span>
                    <div class="me-auto">
                        <div class="fw-bold">{{ $found['name'] }}</div>
                        <div class="small text-secondary">{{ __('Customer since :date', ['date' => $found['since']]) }}</div>
                    </div>
                    <button type="button" wire:click="startOver" class="btn btn-link">{{ __('Change') }}</button>
                </div>
                <form wire:submit="record">
                    <div class="row g-2 mb-3">
                        <div class="col-sm-6">
                            <label class="form-label required" for="v-receipt">{{ __('Receipt number') }}</label>
                            <input id="v-receipt" wire:model="receipt" class="form-control @error('receipt') is-invalid @enderror" maxlength="40" required>
                            @error('receipt')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label required" for="v-amount">{{ __('Purchase amount') }}</label>
                            <input id="v-amount" wire:model="amount" inputmode="decimal" class="form-control @error('amount') is-invalid @enderror" required>
                            @error('amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                    @error('idempotency')<div class="alert alert-danger">{{ $message }}</div>@enderror
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">{{ __('Record visit') }}</button>
                    <div class="form-hint mt-2">{{ __('Check the receipt first. Each receipt counts once per branch.') }}</div>
                </form>
            @endif
        @endif
    </div>
</div>
