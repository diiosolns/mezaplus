// Tabler bundles Bootstrap 5 JavaScript (dropdowns, collapse, modals).
import '@tabler/core/dist/js/tabler.min.js';
import { registerThemeSwitcher } from './theme';
import './forms';

// Alpine.js is provided by Livewire (@livewireScripts); do not import or start it here,
// otherwise Alpine would be initialised twice.
document.addEventListener('alpine:init', () => {
    registerThemeSwitcher(window.Alpine);
});

// Suggest a restaurant address (slug) from its name while the user has not typed one.
// The server re-validates and normalises the slug; this is only a convenience.
window.mezaplusSlugify = (value) => String(value)
    .normalize('NFKD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '')
    .slice(0, 50)
    .replace(/-+$/g, '');
