@extends('layouts.platform')
@section('title', __('E-mail templates'))
@section('content')
<p class="text-secondary mp-form-wide">{{ __('Operational e-mails only; MezaPlus never sends marketing from here. Placeholders in braces are filled in when the e-mail is sent. Text is plain: no HTML.') }}</p>
@foreach ($rows as $row)
    <form method="post" action="{{ route('platform.settings.notifications.update', [$row['event'], $row['locale']]) }}" class="card mb-3 mp-form-wide">
        @csrf @method('PUT')
        <div class="card-header">
            <h2 class="card-title me-auto">{{ __($row['def']['name']) }} · {{ strtoupper($row['locale']) }}</h2>
            @if ($row['saved'])<span class="badge bg-blue-lt">{{ __('Customised') }}</span>@else<span class="badge bg-secondary-lt">{{ __('Built-in text') }}</span>@endif
        </div>
        <div class="card-body">
            <p class="small text-secondary">{{ __('Sent to: :who', ['who' => __($row['def']['recipient'])]) }} · {{ __('Placeholders') }}: @foreach ($row['def']['placeholders'] as $p)<code>{{ '{'.$p.'}' }}</code> @endforeach</p>
            <div class="mb-2">
                <label class="form-label" for="s-{{ $loop->index }}">{{ __('Subject') }}</label>
                <input id="s-{{ $loop->index }}" name="subject" value="{{ $row['subject'] }}" maxlength="150" class="form-control" required>
            </div>
            <div>
                <label class="form-label" for="c-{{ $loop->index }}">{{ __('Text') }}</label>
                <textarea id="c-{{ $loop->index }}" name="content" rows="4" maxlength="5000" class="form-control" required>{{ $row['content'] }}</textarea>
            </div>
        </div>
        <div class="card-footer d-flex gap-2">
            <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
            @if ($row['saved'])<button type="submit" name="reset" value="1" class="btn btn-link" formnovalidate>{{ __('Use the built-in text') }}</button>@endif
        </div>
    </form>
@endforeach
@endsection
