@auth
    <div class="nav-item dropdown">
        <a href="#" class="nav-link d-flex lh-1 text-reset p-0 ms-2" data-bs-toggle="dropdown">
            <span class="visually-hidden">{{ __('Open user menu') }}: </span><span class="avatar avatar-sm" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
            <div class="d-none d-xl-block ps-2">
                <div>{{ auth()->user()->name }}</div>
                <div class="mt-1 small text-secondary">{{ auth()->user()->email }}</div>
            </div>
        </a>
        <div class="dropdown-menu dropdown-menu-end dropdown-menu-arrow">
            <a href="{{ route('account.dashboard') }}" class="dropdown-item">{{ __('Dashboard') }}</a>
            <a href="{{ route('account.profile') }}" class="dropdown-item">{{ __('Profile') }}</a>
            <a href="{{ route('account.security') }}" class="dropdown-item">{{ __('Security') }}</a>
            <div class="dropdown-divider"></div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="dropdown-item">{{ __('Sign out') }}</button>
            </form>
        </div>
    </div>
@endauth
