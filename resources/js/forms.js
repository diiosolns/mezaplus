// Form helpers without inline event handlers, so the Content-Security-Policy can refuse
// inline scripts (ADR-0022 §4):
// - data-confirm on a form or a submit button asks before submitting;
// - data-autosubmit on a select or checkbox submits its form when it changes;
// - data-no-submit on a form stops it from submitting (search filtered on the page).
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) return;
    if (form.hasAttribute('data-no-submit')) {
        event.preventDefault();
        return;
    }
    const button = event.submitter;
    const message = (button && button.dataset.confirm) || form.dataset.confirm;
    if (message && !window.confirm(message)) {
        event.preventDefault();
        event.stopImmediatePropagation();
    }
}, true);

document.addEventListener('change', (event) => {
    const field = event.target;
    if (field instanceof HTMLElement && field.hasAttribute('data-autosubmit') && field.form) {
        field.form.requestSubmit();
    }
});
