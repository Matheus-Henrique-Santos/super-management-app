/**
 * Takes keyboard and screen reader users to the first field with an error.
 *
 * Plain forms come back as a new page, so the field is focused on load. Livewire forms stay
 * on the page: Livewire disables the button while the request runs (and the browser then
 * drops its focus to <body>), so the button being enabled again marks the end of the request.
 * With no field to fix, the focus goes back to the button instead of the top of the page.
 */
(() => {
    const INVALID = '[aria-invalid="true"]';

    const pageField = document.querySelector(`form[method="POST"] ${INVALID}`);
    if (pageField) {
        pageField.focus();
        // Going to the #section of the URL clears the focus once loaded.
        window.addEventListener('load', () => {
            requestAnimationFrame(() => {
                if (document.activeElement === document.body) pageField.focus();
            });
        });
    }

    document.addEventListener(
        'submit',
        ({ target: form, submitter }) => {
            if (!submitter || !form.hasAttribute('wire:submit')) return;

            const observer = new MutationObserver(() => {
                if (submitter.disabled) return;
                observer.disconnect();

                // Next frame: the new HTML, with or without errors, is already in place.
                requestAnimationFrame(() => {
                    const field = form.querySelector(INVALID);
                    if (field) field.focus();
                    else if (submitter.isConnected && document.activeElement === document.body) {
                        submitter.focus({ preventScroll: true });
                    }
                });
            });

            observer.observe(submitter, { attributeFilter: ['disabled'] });
        },
        { capture: true },
    );
})();
