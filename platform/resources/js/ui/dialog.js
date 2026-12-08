// Modals, drawers and confirm dialogs use native <dialog> (focus trap, Esc, inert page).
// Opener: [data-ub-open="id"]. Closer: [data-ub-close]. Focus returns to the opener.
export function initDialogs() {
    const openers = new WeakMap();

    document.addEventListener('click', (event) => {
        const opener = event.target.closest('[data-ub-open]');
        if (opener) {
            const dialog = document.getElementById(opener.dataset.ubOpen);
            if (dialog && typeof dialog.showModal === 'function' && !dialog.open) {
                openers.set(dialog, opener);
                dialog.showModal();
            }
            return;
        }
        const closer = event.target.closest('[data-ub-close]');
        if (closer && closer.closest('dialog')) {
            closer.closest('dialog').close('cancel');
            return;
        }
        // A click on the backdrop closes modals and drawers, never an alertdialog (a decision is needed).
        if (event.target instanceof HTMLDialogElement && event.target.open && event.target.getAttribute('role') !== 'alertdialog') {
            const box = event.target.getBoundingClientRect();
            const inside = event.clientX >= box.left && event.clientX <= box.right && event.clientY >= box.top && event.clientY <= box.bottom;
            if (!inside) event.target.close('cancel');
        }
    });

    document.querySelectorAll('dialog').forEach((dialog) => {
        dialog.addEventListener('close', () => {
            resetOnce(dialog.querySelector('form[data-ub-once]'));
            const opener = openers.get(dialog);
            if (opener && document.contains(opener)) opener.focus();
        });
    });
}

// Duplicate-submit prevention: the first submit disables the submit buttons (CLAUDE.md §9).
export function initOnceForms() {
    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-ub-once')) return;
        if (form.dataset.ubSubmitting === '1') { event.preventDefault(); return; }
        form.dataset.ubSubmitting = '1';
        // Disable after the submit has been collected, so the clicked button's value is sent.
        setTimeout(() => {
            form.querySelectorAll('button[type="submit"]').forEach((button) => {
                button.disabled = true;
                button.setAttribute('aria-busy', 'true');
            });
        });
    });
}

function resetOnce(form) {
    if (!form) return;
    delete form.dataset.ubSubmitting;
    form.querySelectorAll('button[type="submit"]').forEach((button) => {
        button.disabled = false;
        button.removeAttribute('aria-busy');
    });
}
