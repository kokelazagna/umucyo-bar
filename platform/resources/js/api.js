// Client for /api/v1 (D-020): same-origin Sanctum session cookie + XSRF header, JSON in and out.
// F0 ships the client only; screens call it from F1 on. The server stays authoritative for every rule.

export class ApiError extends Error {
    /**
     * @param {number} status HTTP status, 0 for a network failure
     * @param {string} message message safe to show the user
     * @param {Record<string, string[]>} errors validation errors by field (422)
     */
    constructor(status, message, errors = {}, body = null) {
        super(message);
        this.name = 'ApiError';
        this.status = status;
        this.errors = errors;
        this.body = body;
    }

    get isNetwork() { return this.status === 0; }
    get isValidation() { return this.status === 422; }
    get isSessionExpired() { return this.status === 401 || this.status === 419; }
    get isForbidden() { return this.status === 403; }
}

let csrfReady = null;

/** Sanctum sets the XSRF-TOKEN cookie on /sanctum/csrf-cookie; fetch it once before the first write. */
export function ensureCsrf() {
    if (cookie('XSRF-TOKEN')) return Promise.resolve();
    csrfReady ??= fetch('/sanctum/csrf-cookie', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .finally(() => { csrfReady = null; });
    return csrfReady;
}

function cookie(name) {
    const match = document.cookie.match(new RegExp(`(?:^|; )${name}=([^;]*)`));
    return match ? decodeURIComponent(match[1]) : null;
}

/**
 * @param {string} path e.g. "products" or "/sales/12"
 * @param {{method?: string, body?: unknown, query?: Record<string, string|number>, signal?: AbortSignal, quietSession?: boolean}} options
 */
export async function api(path, { method = 'GET', body, query, signal, quietSession = false } = {}) {
    if (method !== 'GET') {
        try { await ensureCsrf(); } catch { /* the request below reports the network error */ }
    }
    const url = new URL(`/api/v1/${String(path).replace(/^\/+/, '')}`, window.location.origin);
    Object.entries(query || {}).forEach(([key, value]) => {
        if (value !== undefined && value !== null && value !== '') url.searchParams.set(key, String(value));
    });

    const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
    const xsrf = cookie('XSRF-TOKEN');
    if (xsrf) headers['X-XSRF-TOKEN'] = xsrf;
    if (body !== undefined) headers['Content-Type'] = 'application/json';

    let response;
    try {
        response = await fetch(url, {
            method,
            headers,
            body: body === undefined ? undefined : JSON.stringify(body),
            credentials: 'same-origin',
            signal,
        });
    } catch (error) {
        if (error?.name === 'AbortError') throw error;
        throw new ApiError(0, 'You appear to be offline. Check the connection and try again.');
    }

    const data = response.status === 204 ? null : await response.json().catch(() => null);
    if (!response.ok) {
        const fallback = {
            401: 'Your session has ended. Sign in again.',
            403: 'You don’t have permission to do this.',
            404: 'This item no longer exists.',
            419: 'Your session has ended. Sign in again.',
            429: 'Too many requests. Wait a moment and try again.',
        }[response.status] || 'Something went wrong. Try again in a moment.';
        const error = new ApiError(response.status, data?.message || fallback, data?.errors || {}, data);
        // Signed-in pages listen for this and offer "Sign in again" (F1). Guest forms pass quietSession.
        if (error.isSessionExpired && !quietSession) document.dispatchEvent(new CustomEvent('ub:session-expired'));
        throw error;
    }
    return data;
}
