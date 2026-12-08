<div class="card">
    <div class="card-header"><h2 class="card-title">{{ __('Redeem a reward') }}</h2></div>
    <div class="card-body">
        @if ($branches->isEmpty())
            <div class="alert alert-secondary mb-0" role="status">{{ __('You cannot redeem rewards at any active branch.') }}</div>
        @else
            <div class="mb-3">
                <label class="form-label" for="r-branch">{{ __('Branch') }}</label>
                <select id="r-branch" wire:model.live="branch" class="form-select @error('branch') is-invalid @enderror">
                    @foreach ($branches as $option)<option value="{{ $option->public_id }}">{{ $option->name }}</option>@endforeach
                </select>
                @error('branch')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>

            @if ($result)
                <div class="alert alert-success" role="status">
                    <div class="fw-bold">{{ $result['replayed'] ? __('This reward was already redeemed with this request.') : __('Reward redeemed.') }}</div>
                    {{ __(':reward · :gives · receipt :receipt', ['reward' => $result['reward'], 'gives' => $result['gives'], 'receipt' => $result['receipt']]) }}
                </div>
                <button type="button" wire:click="startOver" class="btn btn-primary">{{ __('Next reward') }}</button>
            @else
                <form wire:submit="checkCode" class="mb-3">
                    <label class="form-label required" for="r-code">{{ __('Reward code') }}</label>
                    <div class="input-group">
                        <input id="r-code" wire:model="code" class="form-control font-monospace text-uppercase @error('code') is-invalid @enderror" autocomplete="off" maxlength="20" required>
                        <button type="submit" class="btn btn-primary">{{ __('Check') }}</button>
                    </div>
                    @error('code')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    <div class="form-hint">{{ __('The customer shows the 10-character reward code on their phone. Each code can be used once.') }}</div>
                </form>

                @if ($check)
                    <div class="border rounded p-3 mb-3">
                        <div class="d-flex align-items-center gap-2 mb-1">
                            <span class="fw-bold">{{ $check['reward'] }}</span>
                            <span class="badge {{ $check['badge'] }} ms-auto">{{ $check['status'] }}</span>
                        </div>
                        <div>{{ $check['gives'] }}</div>
                        <div class="small text-secondary">{{ __(':name · member :number · code ending :suffix', ['name' => $check['member'], 'number' => $check['number'], 'suffix' => $check['suffix']]) }}</div>
                        <div class="small text-secondary">{{ $check['used'] ? __('Used :date', ['date' => $check['used']]) : __('Valid until :date', ['date' => $check['expires']]) }}</div>
                    </div>
                    @if ($check['usable'])
                        <form wire:submit="redeem">
                            <div class="row g-2 mb-3">
                                <div class="col-sm-6">
                                    <label class="form-label required" for="r-receipt">{{ __('Receipt number') }}</label>
                                    <input id="r-receipt" wire:model="receipt" class="form-control @error('receipt') is-invalid @enderror" maxlength="40" required>
                                    @error('receipt')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-sm-6">
                                    <label class="form-label" for="r-amount">{{ __('Purchase amount (optional)') }}</label>
                                    <input id="r-amount" wire:model="amount" inputmode="decimal" class="form-control @error('amount') is-invalid @enderror">
                                    @error('amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                            </div>
                            @error('redeem')<div class="alert alert-danger">{{ $message }}</div>@enderror
                            @error('idempotency')<div class="alert alert-danger">{{ $message }}</div>@enderror
                            <button type="submit" class="btn btn-success" wire:loading.attr="disabled">{{ __('Give the reward and mark it used') }}</button>
                        </form>
                    @endif
                @endif
            @endif
        @endif
    </div>
</div>
