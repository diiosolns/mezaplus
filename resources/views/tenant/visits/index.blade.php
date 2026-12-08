@extends('layouts.tenant')
@section('title', __('Visits'))
@section('content')
<div class="row row-cards">
    <div class="col-lg-5">
        <livewire:tenant.customer.visit-recorder />
    </div>
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header"><h2 class="card-title">{{ __('Recent visits') }}</h2></div>
            <div class="list-group list-group-flush">
                @forelse ($visits as $visit)
                    <div class="list-group-item">
                        <div class="d-flex align-items-center gap-2">
                            @if ($canViewCustomers)
                                <a href="{{ route('tenant.customers.show', [$tenant, $visit->customer]) }}" class="text-truncate">{{ $visit->customer->displayName() }}</a>
                            @else
                                <span class="text-truncate">{{ $visit->customer->displayName() }}</span>
                            @endif
                            <span class="badge {{ $visit->status->badgeClass() }}">{{ $visit->status->label() }}</span>
                            <span class="ms-auto fw-medium text-nowrap @if ($visit->reversed_at) text-decoration-line-through text-secondary @endif">{{ \App\Support\Money::format((string) $visit->purchase_amount) }}</span>
                        </div>
                        <div class="small text-secondary">
                            {{ $visit->visited_at->setTimezone($tenant->timezone)->format('j M H:i') }} · {{ $visit->branch->name }} · {{ __('Receipt :receipt', ['receipt' => $visit->receipt_reference]) }} · {{ $visit->source->label() }} · {{ $visit->verifier?->name ?? '—' }}
                        </div>
                        @if ($visit->reversed_at)
                            <div class="small text-danger">{{ __('Reversed: :reason', ['reason' => $visit->reversal_reason]) }}</div>
                        @elseif ($canReverse && $visit->visited_at->gte(now()->subDays($reversalDays)))
                            @include('tenant.visits._reverse', ['visit' => $visit])
                        @endif
                    </div>
                @empty
                    <div class="list-group-item text-center text-secondary py-4">{{ __('No visits recorded yet.') }}</div>
                @endforelse
            </div>
            @if ($visits->hasPages())<div class="card-footer">{{ $visits->links() }}</div>@endif
        </div>
    </div>
</div>
@endsection
