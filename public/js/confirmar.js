// Buttons with data-confirm ask before submitting their form (remove member, revoke token...).
// The message comes from an attribute, never from inline script, so names in it stay inert.
document.addEventListener('submit', (event) => {
    const message = event.submitter?.dataset.confirm;

    if (message && !window.confirm(message)) {
        event.preventDefault();
    }
});
