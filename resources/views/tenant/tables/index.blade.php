@extends('layouts.tenant')
@section('title', __('Tables').' — '.$branch->name)
@section('content')
<div class="row row-cards">
    <div class="{{ $canManage ? 'col-lg-8' : 'col-12' }}">
        <div class="card">
            <div class="card-header">
                <form method="GET" class="d-flex gap-2 w-100" role="search">
                    <label class="visually-hidden" for="q">{{ __('Search tables') }}</label>
                    <input id="q" name="q" value="{{ $search }}" class="form-control" placeholder="{{ __('Search by number or name') }}">
                    <button type="submit" class="btn btn-outline-secondary">{{ __('Search') }}</button>
                </form>
            </div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead>
                        <tr>
                            <th>{{ __('Table') }}</th>
                            <th>{{ __('Name') }}</th>
                            <th class="text-end">{{ __('Seats') }}</th>
                            <th>{{ __('Status') }}</th>
                            @if ($canManage)<th class="w-1"><span class="visually-hidden">{{ __('Actions') }}</span></th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($tables as $table)
                            <tr>
                                <td class="fw-medium">{{ $table->table_number }}</td>
                                <td class="text-secondary">{{ $table->name ?? '—' }}</td>
                                <td class="text-end">{{ $table->capacity ?? '—' }}</td>
                                <td><span class="badge {{ $table->status->badgeClass() }}">{{ $table->status->label() }}</span></td>
                                @if ($canManage)
                                    <td class="text-nowrap">
                                        <a href="{{ route('tenant.branches.tables.edit', ['tenant' => $tenant, 'branch' => $branch, 'table' => $table]) }}" class="btn btn-sm btn-outline-primary">{{ __('Edit') }}</a>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-secondary py-4">{{ $search !== '' ? __('No tables match your search.') : __('No tables yet. Add them to print table QR codes later.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($tables->hasPages())<div class="card-footer">{{ $tables->links() }}</div>@endif
        </div>
    </div>
    @if ($canManage)
        <div class="col-lg-4">
            <form method="POST" action="{{ route('tenant.branches.tables.store', ['tenant' => $tenant, 'branch' => $branch]) }}" class="card mb-3" novalidate>
                @csrf
                <div class="card-header"><h2 class="card-title">{{ __('Add a table') }}</h2></div>
                <div class="card-body">
                    @include('tenant.tables._fields', ['table' => null])
                </div>
                <div class="card-footer text-end"><button type="submit" class="btn btn-primary">{{ __('Add table') }}</button></div>
            </form>
            <form method="POST" action="{{ route('tenant.branches.tables.range', ['tenant' => $tenant, 'branch' => $branch]) }}" class="card" novalidate>
                @csrf
                <div class="card-header"><h2 class="card-title">{{ __('Add several tables') }}</h2></div>
                <div class="card-body">
                    <div class="row g-2">
                        <div class="col-4">
                            <label class="form-label" for="prefix">{{ __('Prefix') }}</label>
                            <input id="prefix" name="prefix" value="{{ old('prefix') }}" maxlength="10" class="form-control" placeholder="T">
                        </div>
                        <div class="col-4">
                            <label class="form-label required" for="from">{{ __('From') }}</label>
                            <input id="from" type="number" name="from" value="{{ old('from', 1) }}" min="1" max="9999" class="form-control @error('from', 'range') is-invalid @enderror" required>
                        </div>
                        <div class="col-4">
                            <label class="form-label required" for="to">{{ __('To') }}</label>
                            <input id="to" type="number" name="to" value="{{ old('to', 10) }}" min="1" max="9999" class="form-control @error('to', 'range') is-invalid @enderror" required>
                        </div>
                    </div>
                    @error('from', 'range')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    @error('to', 'range')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    <div class="mt-2">
                        <label class="form-label" for="range_capacity">{{ __('Seats (optional)') }}</label>
                        <input id="range_capacity" type="number" name="range_capacity" value="{{ old('range_capacity') }}" min="1" max="100" class="form-control">
                    </div>
                    <small class="form-hint">{{ __('Up to :max tables at once, for example T1 to T20.', ['max' => $maxRange]) }}</small>
                </div>
                <div class="card-footer text-end"><button type="submit" class="btn btn-outline-primary">{{ __('Add tables') }}</button></div>
            </form>
        </div>
    @endif
</div>
<a href="{{ route('tenant.branches.index', $tenant) }}" class="btn btn-link mt-2 px-0">{{ __('Back to branches') }}</a>
@endsection
