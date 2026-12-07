@extends('layouts.tenant')
@section('title', __('Item library'))
@section('content')
<div class="row row-cards">
    <div class="col-lg-9">
        <div class="card">
            <div class="card-header">
                <form method="GET" class="d-flex flex-wrap gap-2 w-100" role="search">
                    <label class="visually-hidden" for="q">{{ __('Search items') }}</label>
                    <input id="q" name="q" value="{{ $search }}" class="form-control w-auto flex-fill" placeholder="{{ __('Search by name') }}" maxlength="100">
                    <label class="visually-hidden" for="status">{{ __('Status') }}</label>
                    <select id="status" name="status" class="form-select w-auto">
                        <option value="">{{ __('Active and hidden') }}</option>
                        @foreach ($statuses as $option)
                            <option value="{{ $option->value }}" @selected($status === $option)>{{ $option->label() }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="btn btn-outline-secondary">{{ __('Search') }}</button>
                    @if ($canCreate)<a href="{{ route('tenant.menu-items.create', $tenant) }}" class="btn btn-primary ms-auto">{{ __('New item') }}</a>@endif
                </form>
            </div>
            <div class="card-body border-bottom py-2 small text-secondary">
                {{ $limit === null ? __(':used items in use (no limit on your plan).', ['used' => $used]) : __(':used of :limit items in use on your plan. Archived items do not count.', ['used' => $used, 'limit' => $limit]) }}
            </div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead>
                        <tr>
                            <th>{{ __('Item') }}</th>
                            <th class="text-end">{{ __('Price') }}</th>
                            <th>{{ __('In menus') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th class="w-1"><span class="visually-hidden">{{ __('Actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($items as $item)
                            @php $photo = $item->images->firstWhere('is_primary', true); @endphp
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        @if ($photo)
                                            <img src="{{ route('tenant.media.show', ['tenant' => $tenant, 'media' => $photo->media]) }}" alt="" class="avatar rounded" width="40" height="40" loading="lazy">
                                        @else
                                            <span class="avatar rounded"><i class="ti ti-bowl" aria-hidden="true"></i></span>
                                        @endif
                                        <div>
                                            <div class="fw-medium">{{ $item->name }} @if ($item->is_featured)<span class="badge bg-yellow-lt">{{ __('Featured') }}</span>@endif</div>
                                            @if ($item->variants_count > 0)<div class="small text-secondary">{{ trans_choice(':count size|:count sizes', $item->variants_count) }}</div>@endif
                                        </div>
                                    </div>
                                </td>
                                <td class="text-end text-nowrap">{{ \App\Support\Money::format((string) $item->base_price, $item->currency) }}</td>
                                <td class="small text-secondary">{{ $item->categories->map(fn ($c) => $c->menu->name.' › '.$c->name)->unique()->implode(', ') ?: '—' }}</td>
                                <td><span class="badge {{ $item->status->badgeClass() }}">{{ $item->status->label() }}</span></td>
                                <td class="text-nowrap">
                                    @if ($canUpdate)
                                        <a href="{{ route('tenant.menu-items.edit', ['tenant' => $tenant, 'item' => $item]) }}" class="btn btn-sm btn-outline-primary">{{ __('Edit') }}</a>
                                    @endif
                                    @if ($canCreate && $item->status !== \App\Enums\Menu\MenuItemStatus::Archived)
                                        <form method="POST" action="{{ route('tenant.menu-items.duplicate', ['tenant' => $tenant, 'item' => $item]) }}" class="d-inline">@csrf
                                            <button type="submit" class="btn btn-sm btn-ghost-secondary">{{ __('Duplicate') }}</button>
                                        </form>
                                    @endif
                                    @if ($canUpdate)
                                        <form method="POST" action="{{ route('tenant.menu-items.status', ['tenant' => $tenant, 'item' => $item]) }}" class="d-inline">@csrf @method('PATCH')
                                            @if ($item->status === \App\Enums\Menu\MenuItemStatus::Archived)
                                                <button type="submit" name="status" value="hidden" class="btn btn-sm btn-ghost-primary">{{ __('Restore') }}</button>
                                            @else
                                                <button type="submit" name="status" value="archived" class="btn btn-sm btn-ghost-secondary">{{ __('Archive') }}</button>
                                            @endif
                                        </form>
                                    @endif
                                    @if ($canDelete && $item->status === \App\Enums\Menu\MenuItemStatus::Archived)
                                        <form method="POST" action="{{ route('tenant.menu-items.destroy', ['tenant' => $tenant, 'item' => $item]) }}" class="d-inline" onsubmit="return confirm(@js(__('Delete this item and its photos for good?')))">@csrf @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-ghost-danger">{{ __('Delete') }}</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-secondary py-4">{{ $search !== '' ? __('No items match your search.') : __('No items yet. Add your first dish or drink.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($items->hasPages())<div class="card-footer">{{ $items->links() }}</div>@endif
        </div>
    </div>
    <div class="col-lg-3">
        <div class="card mb-3">
            <div class="card-body">
                <a href="{{ route('tenant.modifier-groups.index', $tenant) }}" class="d-block mb-2"><i class="ti ti-adjustments me-1" aria-hidden="true"></i>{{ __('Modifier groups') }}</a>
                <a href="{{ route('tenant.menus.index', $tenant) }}" class="d-block"><i class="ti ti-tools-kitchen-2 me-1" aria-hidden="true"></i>{{ __('Menus') }}</a>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h2 class="card-title">{{ __('Dietary tags') }}</h2></div>
            <ul class="list-group list-group-flush">
                @foreach ($tags as $tag)
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <span>{{ $tag->label() }}</span>
                        @if ($canUpdate && ! $tag->is_default)
                            <form method="POST" action="{{ route('tenant.dietary-tags.destroy', ['tenant' => $tenant, 'tag' => $tag]) }}" onsubmit="return confirm(@js(__('Delete this tag from all items?')))">@csrf @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-icon btn-ghost-danger" aria-label="{{ __('Delete :name', ['name' => $tag->label()]) }}"><i class="ti ti-x" aria-hidden="true"></i></button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if ($canUpdate)
                <form method="POST" action="{{ route('tenant.dietary-tags.store', $tenant) }}" class="card-body border-top" novalidate>
                    @csrf
                    <label class="form-label" for="tag_name">{{ __('Add your own tag') }}</label>
                    <input id="tag_name" name="tag_name" value="{{ old('tag_name') }}" class="form-control @error('tag_name', 'tags') is-invalid @enderror" maxlength="60" placeholder="{{ __('e.g. Contains nuts') }}">
                    @error('tag_name', 'tags')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    @foreach (array_diff_key(\App\Support\Locales::supported(), [$tenant->locale => true]) as $code => $language)
                        <label class="form-label mt-2" for="tag_translation_{{ $code }}">{{ __('Name in :language', ['language' => $language]) }}</label>
                        <input id="tag_translation_{{ $code }}" name="tag_translations[{{ $code }}]" class="form-control" maxlength="60">
                    @endforeach
                    <button type="submit" class="btn btn-outline-primary mt-2">{{ __('Add tag') }}</button>
                </form>
            @endif
        </div>
    </div>
</div>
@endsection
