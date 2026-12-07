<div class="mb-3">
    <label class="form-label required" for="table_number">{{ __('Table number') }}</label>
    <input id="table_number" name="table_number" value="{{ old('table_number', $table?->table_number) }}" maxlength="20" class="form-control @error('table_number') is-invalid @enderror" required>
    <small class="form-hint">{{ __('Unique in this branch, e.g. 12, T4 or Patio-3.') }}</small>
    @error('table_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
</div>
<div class="mb-3">
    <label class="form-label" for="name">{{ __('Name (optional)') }}</label>
    <input id="name" name="name" value="{{ old('name', $table?->name) }}" maxlength="60" class="form-control @error('name') is-invalid @enderror" placeholder="{{ __('e.g. Window booth') }}">
    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
</div>
<div>
    <label class="form-label" for="capacity">{{ __('Seats (optional)') }}</label>
    <input id="capacity" type="number" name="capacity" value="{{ old('capacity', $table?->capacity) }}" min="1" max="100" class="form-control @error('capacity') is-invalid @enderror">
    @error('capacity')<div class="invalid-feedback">{{ $message }}</div>@enderror
</div>
