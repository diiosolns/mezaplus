{{-- Permissions grouped by module. $editable: list of codes that may be ticked (or null = read-only). --}}
<div class="row row-cards">
    @foreach ($modules as $module => $codes)
        <div class="col-md-6 col-xl-4">
            <div class="card card-sm">
                <div class="card-body">
                    <h3 class="h4 mb-2">{{ __(\Illuminate\Support\Str::headline($module)) }}</h3>
                    @foreach ($codes as $code)
                        @php($allowed = $editable !== null && in_array($code, $editable, true))
                        <label class="form-check mb-1">
                            <input class="form-check-input" type="checkbox"
                                @if ($editable !== null) name="permissions[]" value="{{ $code }}" @endif
                                @checked(in_array($code, $granted, true))
                                @disabled(! $allowed)>
                            <span class="form-check-label"><code>{{ $code }}</code></span>
                        </label>
                    @endforeach
                </div>
            </div>
        </div>
    @endforeach
</div>
