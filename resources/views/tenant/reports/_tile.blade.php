{{-- One figure: label, value and its definition (ADR-0021 §1). --}}
<div class="col-6 col-md-4 col-xl-3">
    <div class="card card-sm h-100">
        <div class="card-body">
            <div class="subheader d-flex align-items-center gap-1">{{ $label }}
                @isset($definition)<i class="ti ti-info-circle text-secondary" title="{{ $definition }}" aria-hidden="true"></i><span class="visually-hidden">{{ $definition }}</span>@endisset
            </div>
            <div class="h2 mb-0 mt-1">{{ $value }}</div>
            @isset($hint)<div class="small text-secondary">{{ $hint }}</div>@endisset
        </div>
    </div>
</div>
