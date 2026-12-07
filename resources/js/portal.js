// Customer portal enhancements (ADR-0017): menu search and the current-category chip.
// No framework and nothing stored or sent: search runs on the items already on the page.
const input = document.querySelector('[data-menu-search]');

if (input) {
    input.hidden = false;
    const items = [...document.querySelectorAll('[data-item]')];
    const sections = [...document.querySelectorAll('[data-section]')];
    const empty = document.querySelector('[data-search-empty]');
    const status = document.querySelector('[data-search-status]');

    input.addEventListener('input', () => {
        const words = input.value.toLowerCase().trim().split(/\s+/).filter(Boolean);
        let shown = 0;
        items.forEach((item) => {
            const text = item.dataset.text || '';
            const match = words.every((word) => text.includes(word));
            item.classList.toggle('d-none', !match);
            if (match) shown++;
        });
        sections.forEach((section) => {
            section.classList.toggle('d-none', words.length > 0 && !section.querySelector('[data-item]:not(.d-none)'));
        });
        if (empty) empty.hidden = shown > 0;
        if (status) status.textContent = words.length ? `${shown}` : '';
    });
}

const chips = [...document.querySelectorAll('[data-chip]')];
if (chips.length && 'IntersectionObserver' in window) {
    const byId = new Map(chips.map((chip) => [chip.getAttribute('href').slice(1), chip]));
    const observer = new IntersectionObserver((entries) => {
        entries.filter((e) => e.isIntersecting).forEach((entry) => {
            chips.forEach((chip) => chip.removeAttribute('aria-current'));
            const chip = byId.get(entry.target.id);
            if (chip) {
                chip.setAttribute('aria-current', 'true');
                chip.scrollIntoView({ block: 'nearest', inline: 'center' });
            }
        });
    }, { rootMargin: '-30% 0px -60% 0px' });
    byId.forEach((_, id) => {
        const section = document.getElementById(id);
        if (section) observer.observe(section);
    });
}
