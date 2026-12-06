<div class="nav-item dropdown" x-data="themeSwitcher(@js($themePreference ?? 'auto'), @js(route('preferences.theme')))">
    <a href="#" class="nav-link px-2" data-bs-toggle="dropdown" aria-label="{{ __('Theme') }}" title="{{ __('Theme') }}">
        <i class="ti ti-sun fs-2 hide-theme-dark" aria-hidden="true"></i>
        <i class="ti ti-moon fs-2 hide-theme-light" aria-hidden="true"></i>
    </a>
    <div class="dropdown-menu dropdown-menu-end">
        @foreach (['light' => [__('Light'), 'ti-sun'], 'dark' => [__('Dark'), 'ti-moon'], 'auto' => [__('System'), 'ti-device-desktop']] as $value => [$label, $icon])
            <button type="button" class="dropdown-item" :class="{ 'active': preference === '{{ $value }}' }" x-on:click="set('{{ $value }}')" data-theme-option="{{ $value }}">
                <i class="ti {{ $icon }} me-2" aria-hidden="true"></i>{{ $label }}
            </button>
        @endforeach
    </div>
</div>
