{{-- Plan choice at onboarding (ADR-0014): live plans from the database, proposed TZS prices. --}}
<div class="mb-3">
    <label class="form-label" for="plan">{{ __('Plan') }}</label>
    <select id="plan" name="plan" class="form-select @error('plan') is-invalid @enderror">
        @foreach ($plans as $p)
            @php $price = $p->priceFor(); @endphp
            <option value="{{ $p->code }}" @selected(old('plan', config('billing.default_plan')) === $p->code)>{{ $p->name }}@if ($price) — {{ \App\Support\Money::format((string) $price->price, $price->currency) }} / {{ __('month') }}@endif</option>
        @endforeach
    </select>
    <div class="form-hint">{{ $hint ?? __('Every plan starts with a free trial. You can change the plan later.') }}</div>
    @error('plan')<div class="invalid-feedback">{{ $message }}</div>@enderror
</div>
