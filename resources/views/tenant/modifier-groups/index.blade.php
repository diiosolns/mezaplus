@extends('layouts.tenant')
@section('title', __('Modifier groups'))
@section('content')
<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">{{ __('Modifier groups') }}</h2>
            <p class="card-subtitle">{{ __('Reusable choices such as sauces, sides or extras. Attach them to items in the item form.') }}</p>
        </div>
        <div class="card-actions btn-list">
            <a href="{{ route('tenant.menu-items.index', $tenant) }}" class="btn btn-sm btn-outline-secondary">{{ __('Item library') }}</a>
            @if ($canUpdate)<a href="{{ route('tenant.modifier-groups.create', $tenant) }}" class="btn btn-sm btn-primary">{{ __('New group') }}</a>@endif
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-vcenter card-table">
            <thead>
                <tr>
                    <th>{{ __('Group') }}</th>
                    <th>{{ __('Options') }}</th>
                    <th>{{ __('Customers choose') }}</th>
                    <th class="text-end">{{ __('Items') }}</th>
                    <th>{{ __('Status') }}</th>
                    @if ($canUpdate)<th class="w-1"><span class="visually-hidden">{{ __('Actions') }}</span></th>@endif
                </tr>
            </thead>
            <tbody>
                @forelse ($groups as $group)
                    <tr>
                        <td class="fw-medium">{{ $group->name }}</td>
                        <td class="small text-secondary">{{ $group->options->map(fn ($o) => $o->name.(\App\Support\Money::toCents((string) $o->additional_price) > 0 ? ' (+'.\App\Support\Money::format((string) $o->additional_price, $tenant->currency).')' : ''))->implode(', ') }}</td>
                        <td class="small">{{ $group->min_selection === 0 ? __('Up to :max', ['max' => $group->max_selection]) : __(':min to :max', ['min' => $group->min_selection, 'max' => $group->max_selection]) }}</td>
                        <td class="text-end">{{ $group->items_count }}</td>
                        <td><span class="badge {{ $group->status === \App\Enums\Menu\OptionStatus::Active ? 'bg-green-lt' : 'bg-secondary-lt' }}">{{ $group->status->label() }}</span></td>
                        @if ($canUpdate)
                            <td class="text-nowrap">
                                <a href="{{ route('tenant.modifier-groups.edit', ['tenant' => $tenant, 'group' => $group]) }}" class="btn btn-sm btn-outline-primary">{{ __('Edit') }}</a>
                                <form method="POST" action="{{ route('tenant.modifier-groups.destroy', ['tenant' => $tenant, 'group' => $group]) }}" class="d-inline" onsubmit="return confirm(@js(__('Delete this modifier group?')))">@csrf @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-ghost-danger">{{ __('Delete') }}</button>
                                </form>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-secondary py-4">{{ __('No modifier groups yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
