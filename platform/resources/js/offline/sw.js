// Service worker (F7, D-132). The build (vite.config.js, offlineWorker) writes it to public/sw.js with the
// version and the list of built files. Built files never change under one name, so the saved copy is used
// first. Pages: the server first, the saved copy when there is no answer. API answers, forms and the
// platform console are never touched here: the queue (offline/index.js) is the only way anything is sent.
const VERSION = '__VERSION__';
const ASSETS = __ASSETS__;
const SHELL = `ub-shell-${VERSION}`;
const PAGES = 'ub-pages'; // personal: emptied at sign-out, by another person or bar, and by a new version
const OFFLINE = '/offline';
const SAVED = ['/pos', '/tables', '/tables/order', '/expenses']; // pages that work offline (data-pages of offline-center)
const TAB = '/tables/tabs'; // one empty tab page stands in for every /tables/tabs/{id}; its script fills it
const SLOW = 8000;

self.addEventListener('install', (event) => {
    event.waitUntil((async () => {
        const cache = await caches.open(SHELL);
        await cache.addAll([OFFLINE, ...ASSETS].map((url) => new Request(url, { cache: 'reload' })));
        await self.skipWaiting();
    })());
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        // Saved pages name the files of their version: an open page saves them again (controllerchange).
        const old = (await caches.keys()).filter((key) => key === PAGES || (key.startsWith('ub-shell-') && key !== SHELL));
        await Promise.all(old.map((key) => caches.delete(key)));
        await self.clients.claim();
    })());
});

self.addEventListener('fetch', (event) => {
    const { request } = event;
    const url = new URL(request.url);
    if (request.method !== 'GET' || url.origin !== self.location.origin) return;
    if (url.pathname.startsWith('/build/') || url.pathname.startsWith('/icons/')) event.respondWith(file(request));
    else if (request.mode === 'navigate' && !/^\/(platform|api|_ui)(\/|$)/.test(url.pathname)) event.respondWith(page(request, url.pathname));
});

async function file(request) {
    const saved = await caches.match(request, { ignoreVary: true });
    if (saved) return saved;
    const response = await fetch(request);
    if (response.ok) (await caches.open(SHELL)).put(request, response.clone());
    return response;
}

async function page(request, path) {
    const keep = SAVED.includes(path);
    const pages = await caches.open(PAGES);
    const kept = /^\/tables\/tabs\/\d+$/.test(path) ? TAB : path;
    const saved = keep || kept === TAB ? await pages.match(kept, { ignoreVary: true }) : undefined;
    const answer = fetch(request).then(async (response) => {
        if (keep && response.ok && !response.redirected) await pages.put(path, response.clone());
        else if (keep && response.status === 403) await pages.delete(path); // the role changed
        return response;
    });
    try {
        // With a saved copy, a connection that hangs counts as no connection.
        const response = saved ? await Promise.race([answer, new Promise((_, no) => { setTimeout(() => no(new Error('slow')), SLOW); })]) : await answer;
        return saved && [502, 503, 504].includes(response.status) ? saved : response;
    } catch {
        answer.catch(() => {});
        return saved || (await caches.match(OFFLINE, { ignoreVary: true })) || Response.error();
    }
}
