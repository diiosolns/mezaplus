@extends('layouts.tenant')
@section('title', $reward ? $reward->name : __('New reward'))
@section('content')
@php($v = fn (string $field, $default = '') => old($field, $default))
<div class="row row-cards">
    <div class="col-lg-8">
        <form method="POST" action="{{ $reward ? route('tenant.loyalty.rewards.update', [$tenant, $reward]) : route('tenant.loyalty.rewards.store', [$tenant, $program]) }}" class="card">
            @csrf
            @if ($reward) @method('PUT') @endif
            <div class="card-header"><h2 class="card-title">{{ $reward ? __('Edit reward') : __('New reward') }}</h2></div>
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label required" for="w-name">{{ __('Name') }}</label>
                    <input id="w-name" name="name" value="{{ $v('name', $reward?->name) }}" class="form-control @error('name') is-invalid @enderror" maxlength="80" required>
                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="mb-3">
                    <label class="form-label" for="w-description">{{ __('Description for customers') }}</label>
                    <textarea id="w-description" name="description" rows="2" class="form-control @error('description') is-invalid @enderror" maxlength="500">{{ $v('description', $reward?->description) }}</textarea>
                    @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="mb-3">
                    <label class="form-label required" for="w-units">{{ $program->unit() === \App\Enums\Loyalty\UnitType::Points ? __('Points needed') : __('Stamps needed') }}</label>
                    <input id="w-units" name="required_units" value="{{ $v('required_units', $reward?->required_units) }}" inputmode="numeric" class="form-control @error('required_units') is-invalid @enderror" required>
                    @error('required_units')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <fieldset class="mb-3" x-data="{ type: @js($v('reward_type', $reward?->reward_type?->value ?? 'free_item')) }">
                    <legend class="form-label required">{{ __('The reward gives') }}</legend>
                    @foreach (\App\Enums\Loyalty\RewardType::cases() as $type)
                        <label class="form-check">
                            <input type="radio" class="form-check-input" name="reward_type" value="{{ $type->value }}" x-model="type">
                            <span class="form-check-label">{{ $type->label() }}</span>
                        </label>
                    @endforeach
                    @error('reward_type')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror

                    <div class="mt-2" x-show="type === 'free_item'">
                        <label class="form-label" for="w-item">{{ __('Free item') }}</label>
                        <select id="w-item" name="reward_item" class="form-select @error('reward_item') is-invalid @enderror">
                            <option value="">{{ __('Choose…') }}</option>
                            @foreach ($items as $item)
                                <option value="{{ $item->public_id }}" @selected($v('reward_item', $reward?->item?->public_id) === $item->public_id)>{{ $item->name }}</option>
                            @endforeach
                        </select>
                        @error('reward_item')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="row g-2 mt-1" x-show="type !== 'free_item'">
                        <div class="col-sm-6">
                            <label class="form-label" for="w-value"><span x-text="type === 'percentage' ? @js(__('Percentage off')) : @js(__('Amount off (TZS)'))"></span></label>
                            <input id="w-value" name="reward_value" value="{{ $v('reward_value', $reward?->reward_value) }}" inputmode="decimal" class="form-control @error('reward_value') is-invalid @enderror">
                            @error('reward_value')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-sm-6" x-show="type === 'percentage'">
                            <label class="form-label" for="w-max">{{ __('Maximum discount (optional)') }}</label>
                            <input id="w-max" name="max_discount_amount" value="{{ $v('max_discount_amount', $reward?->max_discount_amount) }}" inputmode="decimal" class="form-control @error('max_discount_amount') is-invalid @enderror">
                            @error('max_discount_amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </fieldset>
                <div class="row g-2 mb-3">
                    <div class="col-sm-4">
                        <label class="form-label" for="w-stock">{{ __('Stock (optional)') }}</label>
                        <input id="w-stock" name="stock_limit" value="{{ $v('stock_limit', $reward?->stock_limit) }}" inputmode="numeric" class="form-control @error('stock_limit') is-invalid @enderror">
                        @error('stock_limit')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label" for="w-limit">{{ __('Per customer (optional)') }}</label>
                        <input id="w-limit" name="per_customer_limit" value="{{ $v('per_customer_limit', $reward?->per_customer_limit) }}" inputmode="numeric" class="form-control @error('per_customer_limit') is-invalid @enderror">
                        @error('per_customer_limit')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label" for="w-validity">{{ __('Voucher valid (days)') }}</label>
                        <input id="w-validity" name="validity_days" value="{{ $v('validity_days', $reward?->validity_days ?? 30) }}" inputmode="numeric" class="form-control @error('validity_days') is-invalid @enderror">
                        @error('validity_days')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="mb-0">
                    <label class="form-label" for="w-sort">{{ __('Order on the list') }}</label>
                    <input id="w-sort" name="sort_order" value="{{ $v('sort_order', $reward?->sort_order ?? 0) }}" inputmode="numeric" class="form-control w-auto @error('sort_order') is-invalid @enderror">
                    @error('sort_order')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
            <div class="card-footer d-flex gap-2">
                <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
                <a href="{{ route('tenant.loyalty.index', $tenant) }}" class="btn btn-link">{{ __('Cancel') }}</a>
            </div>
        </form>
    </div>
    @if ($reward)
        <div class="col-lg-4">
            <div class="card mb-3">
                <div class="card-header"><h3 class="card-title">{{ __('Status') }}</h3></div>
                <div class="card-body">
                    <p><span class="badge {{ $reward->status->badgeClass() }}">{{ $reward->status->label() }}</span></p>
                    <form method="POST" action="{{ route('tenant.loyalty.rewards.status', [$tenant, $reward]) }}" class="d-flex flex-wrap gap-2">
                        @csrf
                        @if ($reward->status !== \App\Enums\Loyalty\RewardStatus::Active)
                            <button name="status" value="active" class="btn btn-sm btn-success">{{ __('Show to customers') }}</button>
                        @else
                            <button name="status" value="inactive" class="btn btn-sm">{{ __('Hide') }}</button>
                        @endif
                        <button name="status" value="archived" class="btn btn-sm btn-outline-danger" onclick="return confirm(@js(__('Archive this reward? Vouchers already issued can still be used.')))">{{ __('Archive') }}</button>
                    </form>
                </div>
            </div>
            <div class="card">
                <div class="card-header"><h3 class="card-title">{{ __('Image') }}</h3></div>
                <div class="card-body">
                    @if ($reward->image)
                        <img src="{{ route('tenant.media.show', [$tenant, $reward->image]) }}" alt="" class="img-fluid rounded mb-2">
                        <form method="POST" action="{{ route('tenant.loyalty.rewards.image.destroy', [$tenant, $reward]) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">{{ __('Remove image') }}</button></form>
                    @endif
                    <form method="POST" action="{{ route('tenant.loyalty.rewards.image.store', [$tenant, $reward]) }}" enctype="multipart/form-data" class="mt-2">
                        @csrf
                        <label class="form-label" for="w-image">{{ __('Upload an image') }}</label>
                        <input id="w-image" type="file" name="image" accept="image/jpeg,image/png,image/webp" class="form-control mb-2" required>
                        <button class="btn btn-sm btn-primary">{{ __('Upload') }}</button>
                    </form>
                </div>
            </div>
        </div>
    @endif
</div>
@endsection
