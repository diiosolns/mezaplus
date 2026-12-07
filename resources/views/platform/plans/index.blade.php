@php use App\Support\Money; @endphp
@extends('layouts.platform')
@section('title', __('Plans'))
@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <div class="text-secondary">{{ __('Proposed pricing in TZS per month. Edit to match the approved prices.') }}</div>
    @if ($canManage)
        <a href="{{ route('platform.plans.create') }}" class="btn btn-primary"><i class="ti ti-plus me-1" aria-hidden="true"></i>{{ __('New plan') }}</a>
    @endif
</div>
<div class="card">
    <div class="table-responsive">
        <table class="table table-vcenter card-table">
            <thead><tr><th>{{ __('Plan') }}</th><th class="text-end">{{ __('Monthly price') }}</th><th class="text-end">{{ __('Trial days') }}</th><th>{{ __('Status') }}</th><th class="text-end">{{ __('Restaurants') }}</th><th class="w-1"></th></tr></thead>
            <tbody>
                @forelse ($plans as $plan)
                    @php $price = $plan->priceFor(); @endphp
                    <tr>
                        <td>{{ $plan->name }} @unless ($plan->is_public)<span class="badge bg-secondary-lt ms-1">{{ __('Hidden') }}</span>@endunless
                            <div class="small text-secondary"><code>{{ $plan->code }}</code></div></td>
                        <td class="text-end">{{ $price ? Money::format((string) $price->price, $price->currency) : '—' }}</td>
                        <td class="text-end">{{ $plan->trial_days }}</td>
                        <td><span class="badge {{ $plan->isAvailable() ? 'bg-green-lt' : 'bg-secondary-lt' }}">{{ $plan->status->label() }}</span></td>
                        <td class="text-end">{{ $counts[$plan->id] ?? 0 }}</td>
                        <td><a href="{{ route('platform.plans.edit', ['plan' => $plan->public_id]) }}" class="btn btn-sm btn-outline-primary">{{ $canManage ? __('Edit') : __('View') }}</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-secondary py-4">{{ __('No plans yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
