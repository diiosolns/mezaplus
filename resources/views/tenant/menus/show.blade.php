@extends('layouts.tenant')
@section('title', $menu->name)
@section('content')
@php
    $days = [1 => __('Monday'), 2 => __('Tuesday'), 3 => __('Wednesday'), 4 => __('Thursday'), 5 => __('Friday'), 6 => __('Saturday'), 7 => __('Sunday')];
    $assigned = $menu->branches->pluck('public_id')->all();
    $translationValues = $menu->translations->mapWithKeys(fn ($t) => [$t->locale => ['name' => $t->name, 'description' => $t->description]])->all();
    $status = $menu->status;
@endphp
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <span class="badge {{ $status->badgeClass() }} fs-5">{{ $status->label() }}</span>
    @if ($menu->published_at && $status === \App\Enums\Tenancy\MenuStatus::Published)
        <span class="text-secondary">{{ __('Published :date', ['date' => $menu->published_at->timezone($tenant->timezone)->isoFormat('LLL')]) }}</span>
    @endif
    <div class="ms-auto btn-list">
        <a href="{{ route('tenant.menus.index', $tenant) }}" class="btn btn-outline-secondary">{{ __('All menus') }}</a>
        <a href="{{ route('tenant.menus.preview', ['tenant' => $tenant, 'menu' => $menu]) }}" class="btn btn-outline-primary"><i class="ti ti-eye me-1" aria-hidden="true"></i>{{ __('Preview') }}</a>
        @if ($canPublish)
            @if ($status === \App\Enums\Tenancy\MenuStatus::Draft)
                <form method="POST" action="{{ route('tenant.menus.publish', ['tenant' => $tenant, 'menu' => $menu]) }}" class="d-inline">@csrf
                    <button type="submit" class="btn btn-success" @disabled(! $check->publishable())>{{ __('Publish') }}</button>
                </form>
            @elseif ($status === \App\Enums\Tenancy\MenuStatus::Published)
                <form method="POST" action="{{ route('tenant.menus.transition', ['tenant' => $tenant, 'menu' => $menu, 'action' => 'unpublish']) }}" class="d-inline">@csrf
                    <button type="submit" class="btn btn-outline-warning">{{ __('Unpublish') }}</button>
                </form>
            @endif
            @if ($status === \App\Enums\Tenancy\MenuStatus::Archived)
                <form method="POST" action="{{ route('tenant.menus.transition', ['tenant' => $tenant, 'menu' => $menu, 'action' => 'restore']) }}" class="d-inline">@csrf
                    <button type="submit" class="btn btn-outline-primary">{{ __('Restore') }}</button>
                </form>
            @else
                <form method="POST" action="{{ route('tenant.menus.transition', ['tenant' => $tenant, 'menu' => $menu, 'action' => 'archive']) }}" class="d-inline" onsubmit="return confirm(@js(__('Archive this menu? Customers will no longer see it.')))">@csrf
                    <button type="submit" class="btn btn-outline-secondary">{{ __('Archive') }}</button>
                </form>
            @endif
        @endif
        @if ($canDelete && $status !== \App\Enums\Tenancy\MenuStatus::Published)
            <form method="POST" action="{{ route('tenant.menus.destroy', ['tenant' => $tenant, 'menu' => $menu]) }}" class="d-inline" onsubmit="return confirm(@js(__('Delete this menu and its categories? Items stay in your item library.')))">@csrf @method('DELETE')
                <button type="submit" class="btn btn-outline-danger">{{ __('Delete') }}</button>
            </form>
        @endif
    </div>
</div>

@if ($status !== \App\Enums\Tenancy\MenuStatus::Archived && (! $check->publishable() || $check->warnings !== []))
    <div class="card mb-3">
        <div class="card-body">
            @if (! $check->publishable())
                <h2 class="h4">{{ $status === \App\Enums\Tenancy\MenuStatus::Published ? __('Customers may not see this menu until you fix:') : __('Before you can publish:') }}</h2>
                <ul class="mb-2">
                    @foreach ($check->problems as $problem)<li>{{ $problem }}</li>@endforeach
                </ul>
                <a href="{{ route('tenant.setup', $tenant) }}">{{ __('Open the setup checklist') }}</a>
            @endif
            @foreach ($check->warnings as $warning)
                <div class="text-warning mt-1"><i class="ti ti-language me-1" aria-hidden="true"></i>{{ $warning }}</div>
            @endforeach
        </div>
    </div>
@endif

<div class="row row-cards">
    <div class="col-lg-5">
        <livewire:tenant.menu.category-sorter :menu="$menu" />
    </div>
    <div class="col-lg-7">
        <livewire:tenant.menu.menu-builder :menu="$menu" />
    </div>

    @if ($canUpdate)
        <div class="col-lg-4">
            <form method="POST" action="{{ route('tenant.menus.update', ['tenant' => $tenant, 'menu' => $menu]) }}" class="card h-100" novalidate>
                @csrf @method('PUT')
                <div class="card-header"><h2 class="card-title">{{ __('Menu details') }}</h2></div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label required" for="name">{{ __('Name') }}</label>
                        <input id="name" name="name" value="{{ old('name', $menu->name) }}" class="form-control @error('name') is-invalid @enderror" maxlength="120" required>
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="description">{{ __('Description') }}</label>
                        <textarea id="description" name="description" rows="2" class="form-control @error('description') is-invalid @enderror" maxlength="{{ config('menu.max_description_length') }}">{{ old('description', $menu->description) }}</textarea>
                        @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    @include('tenant.menus._translation-fields', ['prefix' => 'menu', 'values' => $translationValues])
                </div>
                <div class="card-footer text-end"><button type="submit" class="btn btn-primary">{{ __('Save details') }}</button></div>
            </form>
        </div>
        <div class="col-lg-3">
            <form method="POST" action="{{ route('tenant.menus.branches', ['tenant' => $tenant, 'menu' => $menu]) }}" class="card h-100">
                @csrf @method('PUT')
                <div class="card-header"><h2 class="card-title">{{ __('Branches') }}</h2></div>
                <div class="card-body">
                    <p class="text-secondary small">{{ __('Tick the branches that offer this menu. Leave all unticked to offer it everywhere.') }}</p>
                    @error('branches')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
                    @foreach ($branches as $branch)
                        <label class="form-check">
                            <input class="form-check-input" type="checkbox" name="branches[]" value="{{ $branch->public_id }}" @checked(in_array($branch->public_id, old('branches', $assigned), true))>
                            <span class="form-check-label">{{ $branch->name }}@if (! $branch->isActive()) <span class="text-secondary">({{ __('inactive') }})</span>@endif</span>
                        </label>
                    @endforeach
                </div>
                <div class="card-footer text-end"><button type="submit" class="btn btn-primary">{{ __('Save branches') }}</button></div>
            </form>
        </div>
        <div class="col-lg-5">
            <form method="POST" action="{{ route('tenant.menus.schedule', ['tenant' => $tenant, 'menu' => $menu]) }}" class="card h-100" novalidate>
                @csrf @method('PUT')
                <div class="card-header">
                    <div>
                        <h2 class="card-title">{{ __('When it is available') }}</h2>
                        <p class="card-subtitle">{{ __('Times in :timezone. Leave every day empty to show the menu at all times. An end time earlier than the start runs past midnight.', ['timezone' => $tenant->timezone]) }}</p>
                    </div>
                </div>
                <div class="card-body">
                    @error('schedule')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
                    @foreach ($days as $day => $dayName)
                        @php $periods = old('week.'.$day, $week[$day] ?? []); @endphp
                        <fieldset class="mb-2">
                            <legend class="form-label mb-1">{{ $dayName }}</legend>
                            <div class="d-flex flex-wrap gap-2">
                                @for ($i = 0; $i < $maxPeriods; $i++)
                                    @if ($i === 0 || isset($periods[$i]) || isset($periods[$i - 1]))
                                        <div class="input-group input-group-sm w-auto">
                                            <input type="time" name="week[{{ $day }}][{{ $i }}][starts]" value="{{ $periods[$i]['starts'] ?? '' }}" class="form-control" aria-label="{{ __(':day window :n starts', ['day' => $dayName, 'n' => $i + 1]) }}">
                                            <span class="input-group-text">–</span>
                                            <input type="time" name="week[{{ $day }}][{{ $i }}][ends]" value="{{ $periods[$i]['ends'] ?? '' }}" class="form-control" aria-label="{{ __(':day window :n ends', ['day' => $dayName, 'n' => $i + 1]) }}">
                                        </div>
                                    @endif
                                @endfor
                            </div>
                            @error('schedule.'.$day)<div class="text-danger small">{{ $message }}</div>@enderror
                        </fieldset>
                    @endforeach
                </div>
                <div class="card-footer text-end"><button type="submit" class="btn btn-primary">{{ __('Save schedule') }}</button></div>
            </form>
        </div>
    @endif
</div>
@endsection
