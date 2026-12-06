const STORAGE_KEY = 'mezaplus.theme';

export function resolveTheme(preference) {
    if (preference === 'light' || preference === 'dark') {
        return preference;
    }
    return window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
}

export function applyTheme(preference) {
    document.documentElement.setAttribute('data-bs-theme', resolveTheme(preference));
    document.documentElement.dataset.themePreference = preference;
}

/**
 * Alpine component: <div x-data="themeSwitcher('auto', '/theme')">.
 * Applies immediately, remembers in localStorage and saves on the server (cookie + profile).
 */
export function registerThemeSwitcher(Alpine) {
    Alpine.data('themeSwitcher', (initial, endpoint) => ({
        preference: initial,
        set(value) {
            this.preference = value;
            applyTheme(value);
            try {
                localStorage.setItem(STORAGE_KEY, value);
            } catch (e) {
                // Storage may be unavailable (private mode); the server cookie still persists it.
            }
            const token = document.querySelector('meta[name="csrf-token"]')?.content;
            fetch(endpoint, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token ?? '' },
                credentials: 'same-origin',
                body: JSON.stringify({ theme: value }),
            }).catch(() => {});
        },
    }));

    if (window.matchMedia) {
        window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => {
            const pref = document.documentElement.dataset.themePreference || 'auto';
            if (pref === 'auto') {
                applyTheme('auto');
            }
        });
    }
}
