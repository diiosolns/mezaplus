<div class="nav-item dropdown">
    <a href="#" class="nav-link px-2" data-bs-toggle="dropdown" title="{{ __('Language') }}">
        <i class="ti ti-language fs-2 me-1" aria-hidden="true"></i><span class="visually-hidden">{{ __('Language') }}: </span><span class="text-uppercase small">{{ app()->getLocale() }}</span>
    </a>
    <div class="dropdown-menu dropdown-menu-end">
        @foreach (\App\Support\Locales::supported() as $code => $label)
            <form method="POST" action="{{ route('preferences.locale') }}">
                @csrf
                <input type="hidden" name="locale" value="{{ $code }}">
                <button type="submit" class="dropdown-item @if (app()->getLocale() === $code) active @endif" lang="{{ $code }}">{{ $label }}</button>
            </form>
        @endforeach
    </div>
</div>
