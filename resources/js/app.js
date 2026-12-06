// Tabler bundles Bootstrap 5 JavaScript (dropdowns, collapse, modals).
import '@tabler/core/dist/js/tabler.min.js';
import { registerThemeSwitcher } from './theme';

// Alpine.js is provided by Livewire (@livewireScripts); do not import or start it here,
// otherwise Alpine would be initialised twice.
document.addEventListener('alpine:init', () => {
    registerThemeSwitcher(window.Alpine);
});
