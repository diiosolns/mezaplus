<div class="card">
    <div class="card-header"><h2 class="card-title">{{ __('Award points or stamps') }}</h2></div>
    <div class="card-body">
        @if ($branches->isEmpty())
            <div class="alert alert-secondary mb-0" role="status">{{ __('You cannot award at any branch of the loyalty programme.') }}</div>
        @else
            <div class="mb-3">
                <label class="form-label" for="a-branch">{{ __('Branch') }}</label>
                <select id="a-branch" wire:model.live="branch" class="form-select @error('branch') is-invalid @enderror">
                    @foreach ($branches as $option)<option value="{{ $option->public_id }}">{{ $option->name }}</option>@endforeach
                </select>
                @error('branch')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>

            @if ($result)
                <div class="alert {{ $result['earned'] || $result['bonus'] ? 'alert-success' : 'alert-warning' }}" role="status">
                    <div class="fw-bold">{{ $result['replayed'] ? __('This visit was already recorded.') : __('Visit recorded.') }}</div>
                    {{ __(':name · receipt :receipt · :amount', ['name' => $result['name'], 'receipt' => $result['receipt'], 'amount' => $result['amount']]) }}<br>
                    @if ($result['earned'])<span class="fw-medium">{{ __('Earned :units.', ['units' => $result['earned']]) }}</span>@endif
                    @if ($result['bonus'])<span class="fw-medium">{{ __('Bonus :units.', ['units' => $result['bonus']]) }}</span>@endif
                    @if ($result['why']){{ $result['why'] }}@endif
                    @if ($result['balance'])<br>{{ __('Balance now :units · member :number', ['units' => $result['balance'], 'number' => $result['number']]) }}@endif
                </div>
                <button type="button" wire:click="startOver" class="btn btn-primary">{{ __('Next customer') }}</button>
            @elseif ($found === null)
                <form wire:submit="find">
                    <label class="form-label required" for="a-lookup">{{ __('Visit code or membership number') }}</label>
                    <div class="input-group">
                        <input id="a-lookup" wire:model="lookup" class="form-control font-monospace text-uppercase @error('lookup') is-invalid @enderror" autocomplete="off" maxlength="20" required>
                        <button type="submit" class="btn btn-primary">{{ __('Find') }}</button>
                    </div>
                    @error('lookup')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    <div class="form-hint">{{ __('The customer opens My account and shows the 6-character visit code, or tells you their 8-digit membership number.') }}</div>
                </form>
            @else
                <div class="d-flex align-items-center gap-2 mb-3">
                    <span class="avatar"><i class="ti ti-award" aria-hidden="true"></i></span>
                    <div class="me-auto">
                        <div class="fw-bold">{{ $found['name'] }}</div>
                        <div class="small text-secondary">
                            @if ($found['number']){{ __('Member :number · balance :units', ['number' => $found['number'], 'units' => $found['balance']]) }}@else{{ __('Not a member yet: joins automatically with this visit.') }}@endif
                        </div>
                    </div>
                    <button type="button" wire:click="startOver" class="btn btn-link">{{ __('Change') }}</button>
                </div>
                <form wire:submit="award">
                    <div class="row g-2 mb-3">
                        <div class="col-sm-6">
                            <label class="form-label required" for="a-receipt">{{ __('Receipt number') }}</label>
                            <input id="a-receipt" wire:model="receipt" class="form-control @error('receipt') is-invalid @enderror" maxlength="40" required>
                            @error('receipt')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label required" for="a-amount">{{ __('Amount paid') }}</label>
                            <input id="a-amount" wire:model="amount" inputmode="decimal" class="form-control @error('amount') is-invalid @enderror" required>
                            @error('amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                    @error('award')<div class="alert alert-danger">{{ $message }}</div>@enderror
                    @error('idempotency')<div class="alert alert-danger">{{ $message }}</div>@enderror
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">{{ __('Record visit and award') }}</button>
                    <div class="form-hint mt-2">{{ __('Each receipt counts once per branch. Points are worked out by the system from the amount paid.') }}</div>
                </form>
            @endif
        @endif
    </div>
</div>
