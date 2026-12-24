/**
 * When the session is gone (page left open for hours, logout in another tab), a Livewire action
 * gets a 419 and Livewire asks, in English, "This page has expired. Would you like to refresh the
 * page?". The site says it in Portuguese instead, in its own layout, with a button to reload.
 *
 * Livewire 3 has the `request` hook; Livewire 4 adds `interceptRequest`. Both are tried, and the
 * notice is shown once whichever sees the 419 first.
 */
(() => {
    const show = () => {
        const notice = document.getElementById('session-expired');
        if (!notice) return false;

        notice.hidden = false;
        notice.querySelector('button')?.focus();

        return true;
    };

    const register = () => {
        const livewire = window.Livewire;
        if (!livewire) return;

        if (typeof livewire.interceptRequest === 'function') {
            livewire.interceptRequest(({ onError }) => {
                onError?.(({ response, preventDefault }) => {
                    if (response?.status === 419 && show()) preventDefault();
                });
            });
        }

        livewire.hook?.('request', ({ fail }) => {
            fail?.(({ status, preventDefault }) => {
                if (status === 419 && show()) preventDefault();
            });
        });
    };

    document.getElementById('session-expired')?.querySelector('button')?.addEventListener('click', () => window.location.reload());

    if (window.Livewire) register();
    else document.addEventListener('livewire:init', register, { once: true });
})();
