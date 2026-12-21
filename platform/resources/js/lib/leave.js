// Opening the next page after a save. The button stays busy until that page shows: released earlier, a slow
// connection would let someone press it a second time.
export function leave(url, button) {
    if (button) {
        button.dataset.ubLeaving = '1';
        hold(button);
    }
    if (url) window.location.assign(url);
    else window.location.reload();
}

/** A request runs: the button is locked and shows the spinner. */
export function hold(button) {
    button.disabled = true;
    button.setAttribute('aria-busy', 'true');
}

/** The request is over: the button works again, unless the next page is on its way. */
export function release(button) {
    if (!button || button.dataset.ubLeaving) return;
    button.disabled = false;
    button.removeAttribute('aria-busy');
}

// Back to a page the browser kept as it was: its button must work again.
window.addEventListener('pageshow', (event) => {
    if (!event.persisted) return;
    document.querySelectorAll('[data-ub-leaving]').forEach((button) => {
        delete button.dataset.ubLeaving;
        release(button);
    });
});
