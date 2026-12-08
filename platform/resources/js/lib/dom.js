// Small DOM helpers for page scripts. Text is always set with textContent (never innerHTML with data).

/** Clone the first element of <template id="…">. */
export function fromTemplate(id) {
    const template = document.getElementById(id);
    return template.content.firstElementChild.cloneNode(true);
}

/** Fill [data-field="name"] elements of root with text. */
export function fill(root, values) {
    Object.entries(values).forEach(([name, value]) => {
        root.querySelectorAll(`[data-field="${name}"]`).forEach((el) => { el.textContent = value ?? ''; });
    });
    return root;
}

let sequence = 0;
/** A unique element id for cloned rows (label for/id pairs stay valid). */
export function uid(prefix) {
    sequence += 1;
    return `${prefix}-${sequence}`;
}

/** Idempotency key for one checkout attempt (CheckoutInput::KEY_FORMAT: 8–64 of [A-Za-z0-9._-]). */
export function clientKey() {
    if (window.crypto?.randomUUID) return `pos-${window.crypto.randomUUID()}`;
    return `pos-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 12)}`;
}

export function debounce(fn, wait = 200) {
    let timer;
    return (...args) => { clearTimeout(timer); timer = setTimeout(() => fn(...args), wait); };
}

/** Show a field error below an input (same markup as x-ui.field). */
export function fieldError(input, message) {
    const id = `${input.id}-error`;
    let error = document.getElementById(id);
    if (!error) {
        error = document.createElement('p');
        error.className = 'ub-field__error';
        error.id = id;
        (input.closest('.ub-field') || input.parentElement).append(error);
    }
    error.textContent = message;
    input.setAttribute('aria-invalid', 'true');
    input.setAttribute('aria-describedby', id);
}

export function clearFieldErrors(root) {
    root.querySelectorAll('[aria-invalid="true"]').forEach((el) => { el.removeAttribute('aria-invalid'); el.removeAttribute('aria-describedby'); });
    // Generated messages are removed; a static one ([data-static], part of the page) is only hidden.
    root.querySelectorAll('.ub-field__error').forEach((el) => { if (el.hasAttribute('data-static')) el.hidden = true; else el.remove(); });
}
