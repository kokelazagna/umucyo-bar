// Offline mode (F7, D-131/D-132): is the server reachable, what is saved on this device, and sending it.
// Rules: every action has one key for life, so the server can never run it twice; it is sent in order, and
// only while the person who made it is signed in to the same bar (the server compares again, 409); nothing
// leaves the queue unless the server has it or an owner or manager discards a refused action. The server
// checks prices, stock, roles and the cash session as if the action were made online.
import { api } from '../api';
import { toast } from '../ui/toast';
import { fromTemplate, fill } from '../lib/dom';
import { dateTimeText } from '../lib/format';
import { queue, saved } from './store';

const PROBE = 10000;       // while offline: ask the server again
const AGAIN = 30000;       // while something waits: try again
const FRESH = 15 * 60000;  // refresh the saved catalogue when older
const FLOOR = 2 * 60000;   // the floor changes all the time: refresh it every two minutes
const PAGES = 'ub-pages';
const SIGN_OUT = 'ub-signout-pending';

const state = { el: null, me: null, online: navigator.onLine, items: [], syncing: null, login: false, pause: 0, done: false, leaving: false };
const emit = (name) => document.dispatchEvent(new CustomEvent(name));
const mine = (item) => item.user === state.me?.user && item.org === state.me?.org;
const waiting = (item) => item.status === 'waiting';
const plural = (n, word) => `${n} ${word}${n === 1 ? '' : 's'}`;

export const isOnline = () => state.online;

/** Local time in Kigali, as the server stores it: 2026-12-17T23:50:00. */
function now() {
    return new Intl.DateTimeFormat('sv-SE', { timeZone: 'Africa/Kigali', dateStyle: 'short', timeStyle: 'medium' }).format(new Date()).replace(' ', 'T');
}

// ------------------------------------------------------------ connection
let probing = null;

function setOnline(online) {
    if (online === state.online) return;
    state.online = online;
    if (!online) { state.done = false; watch(); }
    render();
    emit('ub:offline-change');
    if (online) { warm(); send(); }
}

/** Ask the server now; used before an action that has no key of its own (an expense). */
export async function stillOnline() {
    if (state.online && !(await reachable())) setOnline(false);
    return state.online;
}

/** navigator.onLine is true on Wi-Fi without internet, so only an answer of the server counts. */
async function reachable() {
    const stop = new AbortController();
    const timer = setTimeout(() => stop.abort(), 5000);
    try {
        const response = await fetch('/up', { method: 'HEAD', cache: 'no-store', signal: stop.signal });
        return response.ok && !response.redirected;
    } catch { return false; } finally { clearTimeout(timer); }
}

function watch() {
    probing ??= setInterval(async () => {
        if (!(await reachable())) return;
        clearInterval(probing);
        probing = null;
        setOnline(true);
    }, PROBE);
}

// ------------------------------------------------------------ saved data
/** Catalogue, cash session: the last online answer for this person and bar, or undefined. */
export const keep = (key, value) => saved.set(key, { at: Date.now(), value }).catch(() => {});
export const keptRow = (key) => saved.get(key).catch(() => undefined);
export const kept = async (key) => (await keptRow(key))?.value;

/** Actions of this bar waiting on this device, oldest first, whoever made them; with `refused`, those too. */
export const waitingItems = ({ refused = false } = {}) => state.items.filter((i) => i.org === state.me?.org && (refused || waiting(i)));
export const isMine = (item) => mine(item);

/** Base units of each product in sales and orders that wait on this device (of this bar, whoever made them). */
export function waitingStock() {
    const used = new Map();
    waitingItems().forEach((i) => (i.stock || []).forEach(([id, n]) => used.set(id, (used.get(id) || 0) + n)));
    return used;
}

export async function loadCatalogue() {
    const all = [];
    for (let page = 1, last = 1; page <= last && page <= 10; page += 1) { // 1,000 products (B10, G9)
        const response = await api('pos/products', { query: { per_page: 100, page }, timeout: 10000 });
        all.push(...response.data);
        last = response.meta.last_page;
    }
    keep('catalogue', all);
    return all;
}

/** The floor, and the round being taken on a tab, so it can be finished without the connection. */
async function loadFloor() {
    const floor = await api('tables', { quietSession: true, timeout: 10000 });
    keep('floor', floor);
    const taking = floor.data.filter((t) => t.session_id && Number(t.draft_orders) > 0).slice(0, 5);
    for (const t of taking) keep(`tab:${t.session_id}`, (await api(`table-sessions/${t.session_id}`, { quietSession: true, timeout: 10000 })).data);
}

let warming = Promise.resolve();
/** One at a time; `settled` waits for it. */
const warm = () => { warming = warming.then(warmNow); return warming; };

/**
 * Wait (briefly) for this module's own requests before the session changes. A request that started under the
 * old session saves it when it ends, and could undo a sign-out or a switch of bar that happened meanwhile.
 */
export const settled = () => Promise.race([
    Promise.all([warming, state.syncing]),
    new Promise((r) => { setTimeout(r, 8000); }),
]);

/** Make the offline pages ready after signing in once, without visiting them. */
async function warmNow() {
    if (state.leaving) return;
    const paths = JSON.parse(state.el.dataset.pages || '[]');
    if (!state.online || !paths.length || !('caches' in window) || !navigator.serviceWorker?.controller) return;
    try {
        // The data first, then the pages: a page kept without its data would open empty.
        const quiet = { quietSession: true };
        const old = async (key, limit) => Date.now() - ((await keptRow(key))?.at || 0) > limit;
        const step = (need, key, limit, load) => (need && !state.leaving ? old(key, limit).then((stale) => (stale ? load() : null)).catch(() => {}) : null); // one failing step stops none
        await step(paths.some((p) => p !== '/expenses'), 'catalogue', FRESH, loadCatalogue);
        await step(paths.includes('/tables'), 'floor', FLOOR, loadFloor);
        await step(paths.includes('/expenses'), 'expense-categories', FRESH, async () => keep('expense-categories', (await api('expense-categories', quiet)).data));
        await step(paths.includes('/pos'), 'cash', FRESH, async () => keep('cash', (await api('cash/sessions/current', quiet)).data));
        if (state.leaving) return;
        const cache = await caches.open(PAGES);
        await Promise.all(paths.map(async (path) => {
            if (await cache.match(path, { ignoreVary: true })) return;
            const response = await fetch(path, { credentials: 'same-origin' });
            if (response.ok && !response.redirected) await cache.put(path, response);
        }));
    } catch { /* the next page load tries again */ }
}

/** Pages and data of the person who was signed in. The queue stays: it stands for money received. */
async function forget() {
    Object.keys(sessionStorage).filter((key) => /^ub-(pos-order|table-order|tab-round:)/.test(key)).forEach((key) => sessionStorage.removeItem(key));
    await Promise.all([saved.clear().catch(() => {}), 'caches' in window ? caches.delete(PAGES).catch(() => {}) : null]);
}

// ------------------------------------------------------------ queue
const channel = 'BroadcastChannel' in window ? new BroadcastChannel('ub-offline') : null;

async function refresh(tell = true) {
    state.items = await queue.all().catch(() => state.items);
    render();
    emit('ub:offline-items');
    if (tell) channel?.postMessage('changed');
}

/**
 * Save one action. Resolves when it is on disk, rejects when this browser cannot keep it.
 * @param {{ type: string, clientId: string, payload: object, title: string, summary: string, stock?: number[][], table?: object }} action
 */
export async function save(action) {
    if (!state.me) throw new Error('Nobody is signed in.');
    await queue.add({ ...action, ...state.me, createdAt: now(), status: 'waiting', reason: '' }).catch((error) => {
        if (error?.name !== 'ConstraintError') throw error; // this key is saved already
    });
    navigator.storage?.persist?.().catch(() => {});
    await refresh();
    if (state.online) send();
}

async function push(item) {
    const response = await api('sync/push', {
        method: 'POST', quietSession: true, timeout: 20000,
        body: { user_id: item.user, organization_id: item.org, actions: [{ client_id: item.clientId, type: item.type, payload: item.payload, created_at: item.createdAt }] },
    });
    const result = response?.results?.[0];
    if (!result) throw new Error('no result');
    // A repeat counts as sent only when the server says the first one was accepted.
    if (result.status === 'accepted' || (result.status === 'duplicate' && result.message.includes('(accepted)'))) {
        await queue.remove(item.seq);
        return true;
    }
    await queue.put({ ...item, status: 'refused', reason: result.message || 'Refused by the server.' });
    return false;
}

async function sendAll() {
    let sent = 0;
    let renewed = false;
    for (;;) {
        state.items = await queue.all();
        const item = state.items.find((i) => mine(i) && waiting(i)); // oldest first
        if (!item) break;
        render();
        try {
            if (await push(item)) sent += 1;
            state.login = false;
        } catch (error) {
            if (error.status === 419 && !renewed) { // an old token with a live session
                renewed = true;
                const ok = await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' }).then((r) => r.ok, () => false);
                if (ok) continue;
            }
            if (error.isSessionExpired) state.login = true;
            else if (error.status === 409) { if (!state.login) toast('Somebody else signed in on this device. Reload the page.', { variant: 'warning' }); state.login = true; }
            else if (error.status === 429) {
                const pause = Math.min(120, Math.max(1, error.retryAfter || 30)) * 1000;
                state.pause = Date.now() + pause;
                setTimeout(send, pause + 100);
            }
            break; // anything else: keep it and try again later, the key makes that safe
        }
    }
    if (sent) toast(`${plural(sent, 'saved action')} sent.`, { variant: 'success' });
    return sent;
}

/** Send what waits. One tab at a time; a second sender would be harmless but pointless. */
export function send() {
    if (state.syncing || !state.online || !state.me || Date.now() < state.pause || !state.items.some((i) => mine(i) && waiting(i))) return state.syncing || Promise.resolve();
    const work = () => sendAll().catch(() => 0);
    state.syncing = (navigator.locks ? navigator.locks.request('ub-offline-send', { ifAvailable: true }, (lock) => (lock ? work() : 0)) : work())
        .then(async (sent) => {
            state.syncing = null;
            state.done = sent > 0;
            await refresh();
            if (sent) emit('ub:offline-sent');
            setTimeout(() => { state.done = false; render(); }, 4000);
        });
    render();
    return state.syncing;
}

// ------------------------------------------------------------ status bar and list
const HINTS = { // what to do with a refused action
    pos_sale: 'Prices and stock are checked when a sale is sent. If one changed since, record the sale again at the point of sale and discard this one, so it counts once.',
    table_order: 'This order is not on any bill. Check the table first, then record what is missing there and discard this one, so it counts once.',
    table_settle: 'This payment is not in the records. Check the bill of the table, record the money received there and discard this one, so it counts once.',
    expense_create: 'This expense is not in the records. Record it again on the Expenses page and discard this one, so it counts once.',
};
const ICONS = { offline: 'wifi-off', syncing: 'refresh-cw', attention: 'triangle-alert', online: 'wifi' };

function status() {
    const here = state.items.filter((i) => i.org === state.me.org);
    const own = here.filter((i) => mine(i) && waiting(i)).length;
    const refused = here.filter((i) => !waiting(i)).length;
    const others = here.filter((i) => !mine(i) && waiting(i));
    const elsewhere = state.items.length - here.length;
    const count = own ? ` ${plural(own, 'action')} waiting.` : '';
    if (!state.online) {
        const works = document.querySelector('[data-ub-offline-ready]');
        return ['offline', `You are offline. ${works ? `${works.dataset.ubOfflineReady || 'Sales'} are saved on this device.` : 'This page needs the connection.'}${count}`];
    }
    if (state.login && own) return ['attention', `Sign in again to send ${plural(own, 'saved action')}.`];
    if (state.syncing) return ['syncing', `Sending saved actions…${count}`];
    if (refused) return ['attention', `${plural(refused, 'saved action')} refused by the server.${count}`];
    if (own) return ['syncing', `${plural(own, 'saved action')} waiting to be sent.`];
    if (others.length) {
        const names = [...new Set(others.map((i) => i.userName))].join(', ');
        return ['syncing', `${plural(others.length, 'action')} of ${names} waiting. Sent when they sign in here.`];
    }
    if (elsewhere) return ['syncing', `${plural(elsewhere, 'action')} of another bar waiting on this device.`];
    if (state.done) return ['online', 'Back online. Everything was sent.'];
    return null;
}

function render() {
    const { el } = state;
    if (!el || !state.me) return;
    const now_ = status();
    el.hidden = !now_;
    if (now_) {
        const [mode, text] = now_;
        el.className = `ub-offline-bar ub-offline-bar--${mode}`;
        el.querySelector('.ub-offline-bar__status use').setAttribute('href', `#i-${ICONS[mode]}`);
        const label = el.querySelector('.ub-offline-bar__status span');
        if (label.textContent !== text) label.textContent = text; // announced only when it changes
        const own = state.items.some((i) => mine(i) && waiting(i));
        el.querySelector('[data-ub-offline-login]').hidden = !(state.online && state.login && own);
        el.querySelector('[data-ub-offline-send]').hidden = !(state.online && own && !state.login && !state.syncing);
        el.querySelector('[data-ub-offline-review]').hidden = !state.items.some((i) => i.org === state.me.org);
    }
    document.documentElement.style.setProperty('--ub-offline-bar-h', `${el.offsetHeight}px`);
    renderList();
}

function renderList() {
    const items = state.items.filter((i) => i.org === state.me.org); // never the content of another bar
    const canDiscard = state.el.dataset.canDiscard === '1';
    document.querySelector('[data-ub-offline-none]').hidden = items.length > 0;
    document.querySelector('[data-ub-offline-list]').replaceChildren(...items.map((item) => {
        const node = fill(fromTemplate('ub-offline-item'), {
            title: item.title, summary: item.summary,
            made: `Made ${dateTimeText(item.createdAt)} by ${item.userName}`,
            reason: waiting(item) ? '' : `${item.reason}${mine(item) ? '' : ` ${item.userName} can send it again after signing in.`}${canDiscard ? '' : ' Only the owner or a manager can discard it.'}`,
            hint: waiting(item) ? '' : (HINTS[item.type] || ''),
        });
        const badge = node.querySelector('[data-queue-badge]');
        badge.textContent = waiting(item) ? 'Waiting' : 'Refused';
        badge.classList.add(waiting(item) ? 'ub-badge--neutral' : 'ub-badge--danger');
        const [retry, discard, confirm] = ['retry', 'discard', 'confirm'].map((n) => node.querySelector(`[data-queue-${n}]`));
        retry.hidden = waiting(item) || !mine(item);
        discard.hidden = waiting(item) || !canDiscard;
        node.querySelector('[data-queue-actions]').hidden = retry.hidden && discard.hidden;
        retry.addEventListener('click', async () => {
            await queue.put({ ...item, status: 'waiting', reason: '' });
            await refresh();
            send();
        });
        discard.addEventListener('click', () => { discard.hidden = true; confirm.hidden = false; confirm.focus(); });
        confirm.addEventListener('click', async () => {
            await queue.remove(item.seq);
            await refresh();
            emit('ub:offline-sent');
        });
        return node;
    }));
}

// ------------------------------------------------------------ signing out
/** Q3: send first; what cannot be sent stays locked for this person. False = stay signed in. */
export async function beforeSignOut() {
    if (!state.me) return true;
    if (state.online) await Promise.race([send(), new Promise((r) => { setTimeout(r, 15000); })]);
    const left = state.items.filter(mine).length;
    if (left && !(await confirmSignOut(left))) return false;
    state.leaving = true;
    await settled();
    await forget();
    return true;
}

function confirmSignOut(left) {
    const dialog = document.getElementById('ub-offline-signout');
    document.getElementById('ub-offline-signout-text').textContent = `${plural(left, 'action')} saved on this device ${left === 1 ? 'is' : 'are'} not in the bar’s records yet. ${left === 1 ? 'It stays' : 'They stay'} on this device, locked, until you sign in here again.`;
    return new Promise((resolve) => {
        const end = (go) => { dialog.close(); resolve(go); };
        dialog.querySelector('[data-ub-signout-stay]').onclick = () => end(false);
        dialog.querySelector('[data-ub-signout-go]').onclick = () => end(true);
        dialog.oncancel = () => resolve(false);
        dialog.showModal();
    });
}

/** Signing out needs the server. Without it, the next page that reaches the server finishes it. */
export const signOutLater = () => { try { localStorage.setItem(SIGN_OUT, '1'); } catch { /* ignore */ } };

async function finishSignOut() {
    let pending = null;
    try { pending = localStorage.getItem(SIGN_OUT); } catch { /* ignore */ }
    if (!pending) return false;
    if (state.el) {
        try { await api('auth/logout', { method: 'POST', quietSession: true }); } catch (error) { if (error.isNetwork) return true; }
        await forget();
    } else if (window.location.pathname !== '/login' || document.querySelector('[data-ub-offline-page]')) return false; // not the real sign-in page: still signed in on the server
    localStorage.removeItem(SIGN_OUT);
    if (state.el) window.location.assign('/login');
    return !!state.el;
}

// ------------------------------------------------------------ start
function initOfflinePage() {
    const page = document.querySelector('[data-ub-offline-page]');
    if (!page) return;
    page.querySelector('[data-ub-offline-retry]').addEventListener('click', () => window.location.reload());
    if ('caches' in window) {
        page.querySelectorAll('[data-ub-offline-link]').forEach((link) => {
            caches.open(PAGES).then((c) => c.match(link.pathname, { ignoreVary: true })).then((r) => { link.hidden = !r; }).catch(() => {});
        });
    }
}

export async function initOffline() {
    initOfflinePage();
    state.el = document.querySelector('[data-ub-offline]');
    if (await finishSignOut()) return;
    const { el } = state;
    if (!el) return;
    state.me = { user: Number(el.dataset.user), userName: el.dataset.userName, org: Number(el.dataset.org) };

    document.addEventListener('ub:connection', (event) => setOnline(event.detail));
    window.addEventListener('offline', () => setOnline(false));
    window.addEventListener('online', async () => { if (await reachable()) setOnline(true); });
    el.querySelector('[data-ub-offline-send]').addEventListener('click', () => { state.pause = 0; send(); });
    el.querySelector('[data-ub-offline-login]').href = `/login?return=${encodeURIComponent(window.location.pathname)}`;
    channel?.addEventListener('message', () => refresh(false));
    setInterval(send, AGAIN);
    setInterval(() => { if (document.visibilityState === 'visible') warm(); }, FLOOR);

    // Somebody else, or another bar: the pages and data of the last one go.
    const who = `${state.me.user}:${state.me.org}`;
    if ((await saved.get('who').catch(() => who)) !== who) {
        await forget();
        await saved.set('who', who).catch(() => {});
    }

    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.addEventListener('controllerchange', () => warm());
        navigator.serviceWorker.register('/sw.js').catch(() => {}); // no worker (http on the network): online only
    }
    if (!state.online) watch();
    await refresh(false);
    warm();
    send();
}
