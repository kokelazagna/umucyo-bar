// Toasts: success/info/warning leave after 5 s; errors stay until dismissed (UX_STANDARDS §6).
const ICONS = { info: 'info', success: 'circle-check', warning: 'triangle-alert', danger: 'circle-alert' };
const TIMEOUT = 5000;

function arm(toast) {
    const timeout = Number(toast.dataset.timeout || 0);
    if (!timeout) return;
    let timer = setTimeout(() => toast.remove(), timeout);
    // Pause while the pointer or focus is on it (WCAG 2.2.1).
    const pause = () => clearTimeout(timer);
    const resume = () => { timer = setTimeout(() => toast.remove(), timeout); };
    toast.addEventListener('mouseenter', pause);
    toast.addEventListener('mouseleave', resume);
    toast.addEventListener('focusin', pause);
    toast.addEventListener('focusout', resume);
}

function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text) node.textContent = text;
    return node;
}

function icon(name) {
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('class', 'ub-icon');
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('focusable', 'false');
    const use = document.createElementNS('http://www.w3.org/2000/svg', 'use');
    use.setAttribute('href', `#i-${name}`);
    svg.append(use);
    return svg;
}

/** Show a toast. Text only (textContent), never HTML. */
export function toast(message, { variant = 'info', title = null } = {}) {
    const region = document.getElementById('ub-toasts');
    if (!region) return null;
    const item = el('li', `ub-toast${variant === 'info' ? '' : ` ub-toast--${variant}`}`);
    item.dataset.ubToast = '';
    if (variant === 'danger') item.setAttribute('role', 'alert');
    else item.dataset.timeout = String(TIMEOUT);
    const body = el('div', 'ub-toast__body');
    if (title) body.append(el('p', 'ub-alert__title', title));
    body.append(el('div', null, message));
    const close = el('button', 'ub-btn ub-btn--tertiary ub-btn--sm ub-btn--icon');
    close.type = 'button';
    close.dataset.ubToastClose = '';
    close.setAttribute('aria-label', 'Dismiss');
    close.title = 'Dismiss';
    close.append(icon('x'));
    item.append(icon(ICONS[variant] || 'info'), body, close);
    region.append(item);
    arm(item);
    return item;
}

export function initToasts() {
    document.querySelectorAll('[data-ub-toast]').forEach(arm);
    document.addEventListener('click', (event) => {
        const close = event.target.closest('[data-ub-toast-close]');
        if (close) close.closest('[data-ub-toast]')?.remove();
    });
}
