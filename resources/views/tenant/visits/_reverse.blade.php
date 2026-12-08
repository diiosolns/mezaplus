<details class="mt-1">
    <summary class="small text-danger">{{ __('Reverse') }}</summary>
    <form method="POST" action="{{ route('tenant.visits.reverse', [$tenant, $visit]) }}" class="d-flex gap-2 mt-1">
        @csrf
        <label class="visually-hidden" for="reason-{{ $visit->public_id }}">{{ __('Reason') }}</label>
        <input id="reason-{{ $visit->public_id }}" name="reason" class="form-control form-control-sm" minlength="5" maxlength="255" required placeholder="{{ __('Reason (required)') }}">
        <button type="submit" class="btn btn-sm btn-outline-danger">{{ __('Reverse') }}</button>
    </form>
</details>
