@extends('layouts.tenant')
@section('title', __('Review links and feedback settings'))
@section('content')
<div class="row row-cards">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header"><h2 class="card-title">{{ __('Review links') }}</h2></div>
            <div class="card-body small text-secondary">
                {{ __('After leaving feedback, every customer sees these links, whatever rating they gave. Reviews are never rewarded and never asked only of happy customers.') }}
            </div>
            <div class="list-group list-group-flush">
                @forelse ($links as $link)
                    <form method="post" action="{{ route('tenant.feedback.links.update', [$tenant, $link]) }}" class="list-group-item">
                        @csrf @method('PUT')
                        <div class="row g-2 align-items-end">
                            <div class="col-md-3">
                                <label class="form-label small" for="p-{{ $link->public_id }}">{{ __('Site') }}</label>
                                <select id="p-{{ $link->public_id }}" name="provider" class="form-select form-select-sm">
                                    @foreach ($providers as $p)<option value="{{ $p->value }}" @selected($link->provider === $p)>{{ $p->label() }}</option>@endforeach
                                </select>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label small" for="u-{{ $link->public_id }}">{{ __('Address (https://)') }}</label>
                                <input id="u-{{ $link->public_id }}" name="url" value="{{ $link->url }}" class="form-control form-control-sm" maxlength="500" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small" for="l-{{ $link->public_id }}">{{ __('Button text (optional)') }}</label>
                                <input id="l-{{ $link->public_id }}" name="label" value="{{ $link->label }}" class="form-control form-control-sm" maxlength="60">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small" for="b-{{ $link->public_id }}">{{ __('Branch') }}</label>
                                <select id="b-{{ $link->public_id }}" name="branch" class="form-select form-select-sm">
                                    <option value="">{{ __('Whole restaurant') }}</option>
                                    @foreach ($branches as $b)<option value="{{ $b->public_id }}" @selected($link->branch_id === $b->id)>{{ $b->name }}</option>@endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small" for="s-{{ $link->public_id }}">{{ __('Status') }}</label>
                                <select id="s-{{ $link->public_id }}" name="status" class="form-select form-select-sm">
                                    <option value="active" @selected($link->status === 'active')>{{ __('Shown') }}</option>
                                    <option value="inactive" @selected($link->status === 'inactive')>{{ __('Hidden') }}</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small" for="o-{{ $link->public_id }}">{{ __('Order') }}</label>
                                <input id="o-{{ $link->public_id }}" name="sort_order" type="number" min="0" max="999" value="{{ $link->sort_order }}" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3 d-flex gap-1">
                                <button type="submit" class="btn btn-sm btn-primary">{{ __('Save') }}</button>
                                <button type="submit" form="del-{{ $link->public_id }}" class="btn btn-sm btn-outline-danger">{{ __('Remove') }}</button>
                            </div>
                        </div>
                    </form>
                    <form method="post" action="{{ route('tenant.feedback.links.destroy', [$tenant, $link]) }}" id="del-{{ $link->public_id }}" class="d-none">@csrf @method('DELETE')</form>
                @empty
                    <div class="list-group-item text-secondary">{{ __('No review links yet.') }}</div>
                @endforelse
            </div>
            @foreach ($errors->getMessages() as $key => $messages)
                @if (str_starts_with($key, 'link_'))<div class="card-body text-danger small">{{ $messages[0] }}</div>@endif
            @endforeach
            @if ($links->count() < $max)
                <form method="post" action="{{ route('tenant.feedback.links.store', $tenant) }}" class="card-body border-top">
                    @csrf
                    <h3 class="card-title">{{ __('Add a review link') }}</h3>
                    <div class="row g-2 align-items-end">
                        <div class="col-md-3">
                            <label class="form-label" for="new-provider">{{ __('Site') }}</label>
                            <select id="new-provider" name="provider" class="form-select">
                                @foreach ($providers as $p)<option value="{{ $p->value }}" @selected(old('provider') === $p->value)>{{ $p->label() }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label" for="new-url">{{ __('Address (https://)') }}</label>
                            <input id="new-url" name="url" value="{{ old('url') }}" class="form-control @error('new_url') is-invalid @enderror" maxlength="500" placeholder="https://" required>
                            @error('new_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="new-branch">{{ __('Branch') }}</label>
                            <select id="new-branch" name="branch" class="form-select">
                                <option value="">{{ __('Whole restaurant') }}</option>
                                @foreach ($branches as $b)<option value="{{ $b->public_id }}">{{ $b->name }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="new-label">{{ __('Button text (optional)') }}</label>
                            <input id="new-label" name="label" value="{{ old('label') }}" class="form-control" maxlength="60">
                        </div>
                        <div class="col-md-3"><button type="submit" class="btn btn-primary">{{ __('Add') }}</button></div>
                    </div>
                    @foreach ($errors->getMessages() as $key => $messages)
                        @if (str_starts_with($key, 'new_') && $key !== 'new_url')<div class="text-danger small mt-2">{{ $messages[0] }}</div>@endif
                    @endforeach
                </form>
            @endif
        </div>
    </div>
    <div class="col-lg-4">
        <form method="post" action="{{ route('tenant.feedback.settings', $tenant) }}" class="card">
            @csrf @method('PUT')
            <div class="card-header"><h2 class="card-title">{{ __('Notifications') }}</h2></div>
            <div class="card-body">
                <input type="hidden" name="notify" value="0">
                <label class="form-check form-switch">
                    <input type="checkbox" class="form-check-input" name="notify" value="1" @checked($notify)>
                    <span class="form-check-label">{{ __('E-mail staff who reply to feedback when new feedback arrives') }}</span>
                </label>
                <div class="form-hint">{{ __('Branch staff are only told about their branches.') }}</div>
            </div>
            <div class="card-footer"><button type="submit" class="btn btn-primary">{{ __('Save') }}</button></div>
        </form>
        <a href="{{ route('tenant.feedback.index', $tenant) }}" class="btn btn-link mt-2"><i class="ti ti-arrow-left" aria-hidden="true"></i> {{ __('Feedback') }}</a>
    </div>
</div>
@endsection
