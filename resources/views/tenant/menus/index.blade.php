@extends('layouts.tenant')
@section('title', __('Menus'))
@section('content')
<div class="row row-cards">
    <div class="{{ $canCreate ? 'col-lg-8' : 'col-12' }}">
        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">{{ __('Your menus') }}</h2>
                    <p class="card-subtitle">{{ __('Menus share the items in your item library. When several menus are live at once, customers see them in this order.') }}</p>
                </div>
                <div class="card-actions btn-list">
                    <a href="{{ route('tenant.menu-items.index', $tenant) }}" class="btn btn-sm btn-outline-primary">{{ __('Item library') }}</a>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead>
                        <tr>
                            <th>{{ __('Menu') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th class="text-end">{{ __('Categories') }}</th>
                            <th>{{ __('Branches') }}</th>
                            <th class="w-1"><span class="visually-hidden">{{ __('Actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($menus as $menu)
                            <tr>
                                <td><a href="{{ route('tenant.menus.show', ['tenant' => $tenant, 'menu' => $menu]) }}" class="fw-medium">{{ $menu->name }}</a></td>
                                <td><span class="badge {{ $menu->status->badgeClass() }}">{{ $menu->status->label() }}</span></td>
                                <td class="text-end">{{ $menu->categories_count }}</td>
                                <td class="text-secondary">{{ $menu->branches_count === 0 ? __('All branches') : trans_choice(':count branch|:count branches', $menu->branches_count) }}</td>
                                <td class="text-nowrap">
                                    @if ($canUpdate)
                                        <form method="POST" action="{{ route('tenant.menus.move', ['tenant' => $tenant, 'menu' => $menu]) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" name="direction" value="up" class="btn btn-sm btn-icon btn-ghost-secondary" @disabled($loop->first) aria-label="{{ __('Move :name up', ['name' => $menu->name]) }}"><i class="ti ti-arrow-up" aria-hidden="true"></i></button>
                                            <button type="submit" name="direction" value="down" class="btn btn-sm btn-icon btn-ghost-secondary" @disabled($loop->last) aria-label="{{ __('Move :name down', ['name' => $menu->name]) }}"><i class="ti ti-arrow-down" aria-hidden="true"></i></button>
                                        </form>
                                    @endif
                                    <a href="{{ route('tenant.menus.show', ['tenant' => $tenant, 'menu' => $menu]) }}" class="btn btn-sm btn-outline-primary">{{ $canUpdate ? __('Build') : __('View') }}</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @if ($canCreate)
        <div class="col-lg-4">
            <form method="POST" action="{{ route('tenant.menus.store', $tenant) }}" class="card" novalidate>
                @csrf
                <div class="card-header"><h2 class="card-title">{{ __('New menu') }}</h2></div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label required" for="name">{{ __('Name') }}</label>
                        <input id="name" name="name" value="{{ old('name') }}" class="form-control @error('name') is-invalid @enderror" maxlength="120" placeholder="{{ __('e.g. Breakfast, Lunch, Drinks') }}" required>
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="description">{{ __('Description') }}</label>
                        <textarea id="description" name="description" rows="2" class="form-control @error('description') is-invalid @enderror" maxlength="{{ config('menu.max_description_length') }}">{{ old('description') }}</textarea>
                        @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    @include('tenant.menus._translation-fields', ['prefix' => 'new-menu', 'values' => []])
                </div>
                <div class="card-footer text-end"><button type="submit" class="btn btn-primary">{{ __('Create menu') }}</button></div>
            </form>
        </div>
    @endif
</div>
@endsection
