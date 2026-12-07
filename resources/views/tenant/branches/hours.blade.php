@extends('layouts.tenant')
@section('title', __('Opening hours').' — '.$branch->name)
@section('content')
<div class="row row-cards">
    <div class="col-lg-8">
        <form method="POST" action="{{ route('tenant.branches.hours.update', ['tenant' => $tenant, 'branch' => $branch]) }}" class="card" x-data>
            @csrf @method('PUT')
            <div class="card-header">
                <div>
                    <h2 class="card-title">{{ __('Weekly hours') }}</h2>
                    <p class="card-subtitle">{{ __('Times are local to :tz. A closing time earlier than the opening time runs past midnight, e.g. 6 pm to 2 am.', ['tz' => $tenant->timezone]) }}</p>
                </div>
            </div>
            @error('hours')<div class="alert alert-danger m-3 mb-0">{{ $message }}</div>@enderror
            <div class="list-group list-group-flush">
                @foreach (range(1, 7) as $day)
                    @php($periods = old("days.$day", $week[$day]))
                    @php($isOpen = (bool) old("open.$day", $week[$day] !== []))
                    <div class="list-group-item" x-data="{ open: @js($isOpen) }">
                        <div class="row align-items-start g-2">
                            <div class="col-md-3">
                                <label class="form-check form-switch mb-0">
                                    <input type="hidden" name="open[{{ $day }}]" value="0">
                                    <input class="form-check-input" type="checkbox" name="open[{{ $day }}]" value="1" x-model="open" @checked($isOpen)>
                                    <span class="form-check-label fw-medium">{{ \App\Services\Restaurant\BranchHoursService::dayName($day) }}</span>
                                </label>
                                <div class="small text-secondary" x-show="!open">{{ __('Closed') }}</div>
                            </div>
                            <div class="col-md-9" x-show="open" x-cloak>
                                @foreach (range(0, $max - 1) as $i)
                                    <div class="d-flex gap-2 align-items-center mb-1">
                                        <label class="visually-hidden" for="d{{ $day }}o{{ $i }}">{{ __('Opens') }}</label>
                                        <input id="d{{ $day }}o{{ $i }}" type="time" class="form-control form-control-sm w-auto" name="days[{{ $day }}][{{ $i }}][opens]" value="{{ $periods[$i]['opens'] ?? '' }}">
                                        <span aria-hidden="true">–</span>
                                        <label class="visually-hidden" for="d{{ $day }}c{{ $i }}">{{ __('Closes') }}</label>
                                        <input id="d{{ $day }}c{{ $i }}" type="time" class="form-control form-control-sm w-auto" name="days[{{ $day }}][{{ $i }}][closes]" value="{{ $periods[$i]['closes'] ?? '' }}">
                                        @if ($i > 0)<span class="small text-secondary">{{ __('optional') }}</span>@endif
                                    </div>
                                @endforeach
                                @error("hours.$day")<div class="text-danger small">{{ $message }}</div>@enderror
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="card-footer d-flex justify-content-between">
                <a href="{{ route('tenant.branches.edit', ['tenant' => $tenant, 'branch' => $branch]) }}" class="btn btn-link">{{ __('Back to branch') }}</a>
                <button type="submit" class="btn btn-primary">{{ __('Save hours') }}</button>
            </div>
        </form>
    </div>
    <div class="col-lg-4">
        <div class="card mb-3">
            <div class="card-body">
                <div class="text-secondary small">{{ __('Now in :tz', ['tz' => $tenant->timezone]) }}: {{ $localNow->format('D H:i') }}</div>
                @if (! $hasHours)
                    <span class="badge bg-warning-lt mt-1">{{ __('Opening hours not set') }}</span>
                @elseif ($openNow)
                    <span class="badge bg-green-lt mt-1">{{ __('Open now') }}</span>
                @else
                    <span class="badge bg-secondary-lt mt-1">{{ __('Closed now') }}</span>
                @endif
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h2 class="card-title">{{ __('Special hours') }}</h2></div>
            <div class="list-group list-group-flush">
                @forelse ($exceptions as $exception)
                    <div class="list-group-item d-flex justify-content-between align-items-center">
                        <div>
                            <div class="fw-medium">{{ $exception->date->translatedFormat('D j M Y') }}</div>
                            <div class="small text-secondary">
                                {{ $exception->is_closed ? __('Closed') : substr($exception->opens_at, 0, 5).'–'.substr($exception->closes_at, 0, 5) }}
                                @if ($exception->note) · {{ $exception->note }}@endif
                            </div>
                        </div>
                        <form method="POST" action="{{ route('tenant.branches.hours.exceptions.destroy', ['tenant' => $tenant, 'branch' => $branch, 'hourException' => $exception]) }}" onsubmit="return confirm(@js(__('Remove these special hours?')))">
                            @csrf @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-ghost-danger" aria-label="{{ __('Remove') }}"><i class="ti ti-trash" aria-hidden="true"></i></button>
                        </form>
                    </div>
                @empty
                    <div class="list-group-item text-secondary">{{ __('No special hours. Add holidays or events below.') }}</div>
                @endforelse
            </div>
            <form method="POST" action="{{ route('tenant.branches.hours.exceptions.store', ['tenant' => $tenant, 'branch' => $branch]) }}" class="card-body border-top" x-data="{ closed: @js((bool) old('closed', true)) }">
                @csrf
                <div class="mb-2">
                    <label class="form-label required" for="ex_date">{{ __('Date') }}</label>
                    <input id="ex_date" type="date" name="date" value="{{ old('date') }}" min="{{ $localNow->toDateString() }}" class="form-control @error('date', 'exception') is-invalid @enderror" required>
                    @error('date', 'exception')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <input type="hidden" name="closed" :value="closed ? 1 : 0" value="1">
                <div class="mb-2">
                    <label class="form-check"><input class="form-check-input" type="radio" name="ex_kind" :checked="closed" @change="closed = true" checked> <span class="form-check-label">{{ __('Closed all day') }}</span></label>
                    <label class="form-check"><input class="form-check-input" type="radio" name="ex_kind" :checked="!closed" @change="closed = false"> <span class="form-check-label">{{ __('Special opening times') }}</span></label>
                </div>
                <div class="d-flex gap-2 mb-2" x-show="!closed" x-cloak>
                    <label class="visually-hidden" for="ex_opens">{{ __('Opens') }}</label>
                    <input id="ex_opens" type="time" name="opens" value="{{ old('opens') }}" class="form-control @error('opens', 'exception') is-invalid @enderror">
                    <label class="visually-hidden" for="ex_closes">{{ __('Closes') }}</label>
                    <input id="ex_closes" type="time" name="closes" value="{{ old('closes') }}" class="form-control @error('closes', 'exception') is-invalid @enderror">
                </div>
                @error('opens', 'exception')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
                @error('closes', 'exception')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
                <div class="mb-2">
                    <label class="form-label" for="ex_note">{{ __('Note (optional)') }}</label>
                    <input id="ex_note" name="note" value="{{ old('note') }}" maxlength="120" class="form-control" placeholder="{{ __('e.g. Public holiday') }}">
                </div>
                <button type="submit" class="btn btn-outline-primary w-100">{{ __('Add special hours') }}</button>
            </form>
        </div>
    </div>
</div>
@endsection
