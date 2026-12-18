// A dialog form that sends one money action to /api/v1 (F4c: cash deposits, withdrawals and close, debt
// payments, expenses). These endpoints take no client_id (finding F4-1), so the form never retries by
// itself: the button is locked while the request runs, 422 errors go next to their fields, and a lost
// answer (network or server error) reloads what the server holds now and asks the person to check it.
import { api } from '../api';
import { clearFieldErrors, fieldError } from './dom';

export const lostAnswer = (error) => error?.isNetwork || (error?.status ?? 0) >= 500;

export function formAlert(form, message) {
    const alert = form.querySelector('[data-ub-form-error]');
    if (!alert) return;
    alert.querySelector('[data-ub-form-error-text]').textContent = message;
    alert.hidden = !message;
    if (message) alert.focus?.();
}

/**
 * @param {HTMLFormElement} form
 * @param {{ path: () => string, payload: (form: HTMLFormElement) => object,
 *           onSuccess: (response: object) => void, onLost: () => void, lostText: string,
 *           check?: (form: HTMLFormElement) => string|null, explain?: (errors: object) => string|null,
 *           instead?: (form: HTMLFormElement) => Promise<boolean> }} options
 *   check:   a message that stops the submit before any request (empty required field), or null
 *   instead: does the work without this request (F7b: saves it on this device) and answers true; a thrown Error is shown
 *   explain: turns a 422 into a clearer form message (e.g. no open cash session), or null
 */
export function bindActionForm(form, { path, payload, onSuccess, onLost, lostText, check, explain, instead }) {
    const submit = form.querySelector('[type="submit"]');
    const dialog = form.closest('dialog');
    let busy = false;
    dialog?.addEventListener('cancel', (event) => { if (busy) event.preventDefault(); });
    form.addEventListener('input', (event) => {
        if (event.target.getAttribute?.('aria-invalid') === 'true') clearFieldErrors(event.target.closest('.ub-field') || form);
    });
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (busy) return;
        clearFieldErrors(form);
        formAlert(form, '');
        const stop = check?.(form);
        if (stop) { formAlert(form, stop); return; }
        busy = true;
        submit.disabled = true;
        submit.setAttribute('aria-busy', 'true');
        try {
            if (await instead?.(form)) { dialog?.close(); return; }
            const response = await api(path(), { method: 'POST', body: payload(form) });
            dialog?.close();
            onSuccess(response);
        } catch (error) {
            if (error?.isSessionExpired) return;
            if (error?.isValidation) {
                let first = null;
                Object.entries(error.errors || {}).forEach(([name, list]) => {
                    const input = form.elements[name];
                    if (input instanceof HTMLElement) { fieldError(input, [].concat(list)[0]); first ||= input; }
                });
                const clear = explain?.(error.errors || {});
                if (clear) formAlert(form, clear);
                if (first) first.focus();
                else if (!clear) formAlert(form, error.message);
            } else if (lostAnswer(error)) {
                formAlert(form, lostText);
                onLost();
            } else {
                formAlert(form, error?.message || 'That did not work. Try again.');
            }
        } finally {
            busy = false;
            submit.disabled = false;
            submit.removeAttribute('aria-busy');
        }
    });
}

/** Opening a dialog starts it clean: values reset, old errors gone. */
export function resetActionForm(form) {
    form.reset();
    clearFieldErrors(form);
    formAlert(form, '');
}

/** "1,500.00" or "1500" → "1500" for the API (the server parses and rounds). */
export const amountValue = (input) => String(input?.value || '').replace(/,/g, '').trim();
