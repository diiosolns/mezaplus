{{-- Manual payment fields (ADR-0014). $idempotencyKey makes double submission harmless. --}}
<input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', $idempotencyKey) }}">
<div class="row g-2">
    <div class="col-md-6">
        <label class="form-label required" for="amount">{{ __('Amount (:currency)', ['currency' => $invoice->currency]) }}</label>
        <input id="amount" name="amount" type="number" step="0.01" min="0.01" max="{{ $invoice->balance() }}" class="form-control @error('amount') is-invalid @enderror" value="{{ old('amount', $invoice->balance()) }}" required>
        @error('amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6">
        <label class="form-label required" for="method">{{ __('Method') }}</label>
        <select id="method" name="method" class="form-select @error('method') is-invalid @enderror" required>
            @foreach ($methods as $method)
                <option value="{{ $method->value }}" @selected(old('method') === $method->value)>{{ $method->label() }}</option>
            @endforeach
        </select>
        @error('method')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6">
        <label class="form-label required" for="reference">{{ __('Payment reference') }}</label>
        <input id="reference" name="reference" class="form-control @error('reference') is-invalid @enderror" maxlength="100" value="{{ old('reference') }}" required autocomplete="off">
        <div class="form-hint">{{ __('The transaction or receipt number from your bank or mobile money message.') }}</div>
        @error('reference')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6">
        <label class="form-label" for="paid_at">{{ __('Date paid') }}</label>
        <input id="paid_at" name="paid_at" type="date" class="form-control @error('paid_at') is-invalid @enderror" value="{{ old('paid_at') }}" max="{{ now()->format('Y-m-d') }}">
        @error('paid_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-12">
        <label class="form-label" for="notes">{{ __('Notes (optional)') }}</label>
        <textarea id="notes" name="notes" class="form-control @error('notes') is-invalid @enderror" rows="2" maxlength="255">{{ old('notes') }}</textarea>
        @error('notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
</div>
