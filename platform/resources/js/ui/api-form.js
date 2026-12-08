// Forms that talk to /api/v1 (F1). <form data-ub-api="METHOD path"> sends its fields as JSON through api.js.
//   data-ub-success="redirect" + data-ub-redirect="/url" | "toast" (+ data-ub-message) | "swap" | "reload"
//                   | "event" (dispatches ub:api-success on the form, detail = the response)
//   data-ub-reset   clears the fields after success (password forms)
//   data-ub-guest   sign-in pages: a 401/419 is shown in the form, not as "session ended"
// 422 errors are written next to their fields (aria-invalid + aria-describedby); other errors go to
// the form alert. The submit button is disabled while the request runs (no duplicate submissions).
import { api } from '../api';
import { toast } from './toast';

function fieldError(form, name, message) {
    const input = form.querySelector(`[name="${CSS.escape(name)}"]`);
    if (!input) return false;
    const id = input.id || `f-${name}`;
    const errorId = `${id}-error`;
    let error = document.getElementById(errorId);
    if (!error) {
        error = document.createElement('p');
        error.className = 'ub-field__error';
        error.id = errorId;
        error.dataset.ubGenerated = '';
        (input.closest('.ub-field') || input.parentElement).append(error);
    }
    error.textContent = message;
    input.setAttribute('aria-invalid', 'true');
    const described = new Set((input.getAttribute('aria-describedby') || '').split(' ').filter(Boolean));
    described.add(errorId);
    input.setAttribute('aria-describedby', [...described].join(' '));
    return input;
}

function clearField(input) {
    input.removeAttribute('aria-invalid');
    const ids = (input.getAttribute('aria-describedby') || '').split(' ').filter(Boolean);
    ids.filter((id) => id.endsWith('-error')).forEach((id) => document.getElementById(id)?.remove());
    const kept = ids.filter((id) => !id.endsWith('-error'));
    if (kept.length) input.setAttribute('aria-describedby', kept.join(' '));
    else input.removeAttribute('aria-describedby');
}

function clearErrors(form) {
    form.querySelectorAll('[aria-invalid="true"]').forEach(clearField);
    form.querySelectorAll('.ub-field__error').forEach((error) => error.remove());
    const alert = form.querySelector('[data-ub-form-error]');
    if (alert) alert.hidden = true;
}

function formAlert(form, message) {
    const alert = form.querySelector('[data-ub-form-error]');
    if (!alert) { toast(message, { variant: 'danger' }); return; }
    alert.querySelector('[data-ub-form-error-text]').textContent = message;
    alert.hidden = false;
    alert.focus?.();
}

function body(form) {
    const data = {};
    new FormData(form).forEach((value, key) => { data[key] = typeof value === 'string' ? value : ''; });
    return data;
}

async function submit(form) {
    const [method, path] = form.dataset.ubApi.split(/\s+/, 2);
    const submitter = form.querySelector('button[type="submit"]');
    clearErrors(form);
    submitter?.setAttribute('aria-busy', 'true');
    if (submitter) submitter.disabled = true;
    try {
        const response = await api(path, { method, body: body(form), quietSession: form.hasAttribute('data-ub-guest') });
        const mode = form.dataset.ubSuccess || 'toast';
        if (mode === 'redirect') { window.location.assign(form.dataset.ubRedirect || '/'); return; }
        if (mode === 'reload') { window.location.reload(); return; }
        if (mode === 'event') { form.dispatchEvent(new CustomEvent('ub:api-success', { bubbles: true, detail: response })); }
        else if (mode === 'swap') {
            const scope = form.closest('[data-ub-swap]');
            const target = scope?.parentElement.querySelector('[data-ub-swap-target]');
            if (scope && target) { scope.hidden = true; target.hidden = false; target.querySelector('h1, h2, [tabindex]')?.setAttribute('tabindex', '-1'); target.querySelector('h1, h2')?.focus(); }
        } else {
            toast(form.dataset.ubMessage || response?.message || 'Saved.', { variant: 'success' });
        }
        if (form.hasAttribute('data-ub-reset')) form.reset();
    } catch (error) {
        if (error?.name === 'AbortError') return;
        let first = null;
        Object.entries(error.errors || {}).forEach(([name, messages]) => {
            const input = fieldError(form, name, [].concat(messages)[0]);
            first ||= input;
        });
        if (first) first.focus();
        else formAlert(form, error.message || 'Something went wrong. Try again in a moment.');
    } finally {
        if (submitter) { submitter.disabled = false; submitter.removeAttribute('aria-busy'); }
    }
}

export function initApiForms() {
    // A field's server error goes away as soon as the user changes that field.
    document.addEventListener('input', (event) => {
        const input = event.target;
        if (input.closest?.('form[data-ub-api]') && input.getAttribute('aria-invalid') === 'true') clearField(input);
    });
    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.dataset.ubApi) return;
        event.preventDefault();
        if (form.dataset.ubBusy === '1') return;
        form.dataset.ubBusy = '1';
        submit(form).finally(() => { delete form.dataset.ubBusy; });
    });
}
