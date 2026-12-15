// Forms with a data-confirm button (or a data-confirm on the form itself) ask before
// submitting: remove member, revoke token... The message comes from an attribute, never
// from inline script, so names in it stay inert.
//
// event.submitter is missing on older browsers and on scripted submits (requestSubmit()
// with no button), so a destructive form never goes out unasked: without a known
// submitter, the form's own data-confirm or its first confirming button is used.
document.addEventListener('submit', (event) => {
    const form = event.target;

    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    const button = event.submitter instanceof HTMLElement ? event.submitter : null;
    const message = button?.dataset.confirm
        ?? (button ? undefined : form.querySelector('[type="submit"][data-confirm]')?.dataset.confirm)
        ?? form.dataset.confirm;

    if (message && !window.confirm(message)) {
        event.preventDefault();
    }
});
