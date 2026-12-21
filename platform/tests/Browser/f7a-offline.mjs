// F7a browser checks (D-132): offline mode with the connection really cut. The browser talks to a small
// proxy in this script; the proxy drops connections, loses answers or says 429. navigator.onLine stays
// true meanwhile, like Wi-Fi without internet.
//
//   1. server:   DB_DATABASE=umucyo_f1_browser_test APP_ENV=local APP_URL=http://localhost:8012
//              SANCTUM_STATEFUL_DOMAINS=localhost:8012 php artisan serve --port=8002 --no-reload
//   2. node tests/Browser/f7a-offline.mjs [server-port=8002] [screenshot-dir]
//
// The script first resets products and stock with f2a-pos-sales.mjs --seed-only (a run sells about 12 Fanta).
// Only the throwaway database umucyo_f1_browser_test. Never umucyo_dev or real data.
import { chromium } from '@playwright/test';
import { AxeBuilder } from '@axe-core/playwright';
import { mkdirSync } from 'node:fs';
import { promisify } from 'node:util';
import http from 'node:http';
import { execFile as execFileRaw } from 'node:child_process';

const TARGET = Number(process.argv[2] || 8002);
const SHOTS = process.argv[3] || null;
const PORT = 8012;
const BASE = `http://localhost:${PORT}`;
const PASSWORD = 'Browser-Test-1'; // local test value from f1-seed.php
const WIDTHS = [320, 375, 390, 768, 1024, 1280, 1440, 1920];
if (SHOTS) mkdirSync(SHOTS, { recursive: true });

// ---------------------------------------------------------------- the connection
const net = { up: true, lose: null, limit: 0, pushes: 0 };
const proxy = http.createServer((req, res) => {
    if (!net.up) { req.socket.destroy(); return; }
    const isPush = req.url.startsWith('/api/v1/sync/push');
    if (isPush) net.pushes += 1;
    if (isPush && net.limit > 0) {
        net.limit -= 1;
        res.writeHead(429, { 'Retry-After': '2', 'Content-Type': 'application/json' });
        res.end('{"message":"Too Many Attempts."}');
        return;
    }
    const forward = http.request({ host: '127.0.0.1', port: TARGET, method: req.method, path: req.url, headers: req.headers }, (answer) => {
        if (net.lose && req.method === 'POST' && req.url.startsWith(net.lose)) { // the server acted, nobody hears it
            net.lose = null;
            answer.resume();
            answer.on('end', () => { net.up = false; req.socket.destroy(); });
            return;
        }
        res.writeHead(answer.statusCode, answer.headers);
        answer.pipe(res);
    });
    forward.on('error', () => req.socket.destroy());
    req.pipe(forward);
});
await new Promise((r) => { proxy.listen(PORT, r); });

await promisify(execFileRaw)(process.execPath, ['tests/Browser/f2a-pos-sales.mjs', BASE, '--seed-only']);

// ---------------------------------------------------------------- helpers
const browser = await chromium.launch();
const checks = [];
const check = (name, ok, detail = '') => { checks.push({ ok: !!ok }); console.log(`${ok ? 'PASS' : 'FAIL'}  ${name}${ok || !detail ? '' : `  → ${detail}`}`); };

async function device(options = {}) {
    const context = await browser.newContext({ viewport: { width: 1280, height: 900 }, ...options });
    const page = await context.newPage();
    page.errors = [];
    page.on('console', (m) => { if (m.type() === 'error' && !/Failed to load resource|net::ERR_/.test(m.text())) page.errors.push(m.text()); });
    page.on('pageerror', (e) => page.errors.push(String(e)));
    return { context, page };
}
async function signIn(page, username, path = '/login') {
    await page.goto(BASE + path);
    await page.locator('input[name="login"]').fill(username);
    await page.locator('input[name="password"]').fill(PASSWORD);
    await Promise.all([page.waitForURL((u) => !u.pathname.startsWith('/login')), page.getByRole('button', { name: 'Sign in' }).click()]);
}
const call = (page, path, options = {}) => page.evaluate(async ([p, o]) => {
    try { return { ok: true, body: await window.ub.api(p, o) }; } catch (e) { return { ok: false, status: e.status, message: e.message }; }
}, [path, options]);
const salesTotal = async (page) => (await call(page, 'sales', { query: { per_page: 10 } })).body.meta.total;
const bar = (page) => page.locator('[data-ub-offline]');
const barSays = (page, text, timeout = 30000) => page.waitForFunction((t) => {
    const el = document.querySelector('[data-ub-offline]');
    return el && !el.hidden && el.textContent.includes(t);
}, text, { timeout }).then(() => true, () => false);
const barGone = (page) => page.waitForFunction(() => document.querySelector('[data-ub-offline]')?.hidden, null, { timeout: 40000 }).then(() => true, () => false);
const tile = (page, name) => page.locator('[data-pos-tiles] .ub-product-tile', { hasText: name });
const openPos = async (page) => { await page.goto(`${BASE}/pos`); await tile(page, 'Fanta').waitFor(); };
const queued = (page) => page.evaluate(() => new Promise((resolve) => {
    const open = indexedDB.open('umucyo_offline');
    open.onsuccess = () => { const r = open.result.transaction('queue').objectStore('queue').getAll(); r.onsuccess = () => { open.result.close(); resolve(r.result); }; };
}));
/** One Fanta paid in full; resolves when "Saved on this device" shows. */
async function sellOffline(page, method = null) {
    await tile(page, 'Fanta').click();
    if (method) await page.locator('[data-pos-pay-method]').first().selectOption(method);
    await page.locator('[data-pos-charge]').click();
    await page.locator('#pos-kept').waitFor({ state: 'visible', timeout: 15000 });
    await page.locator('#pos-kept').getByRole('button', { name: 'New sale' }).click();
}
const cut = async (page) => { net.up = false; await call(page, 'auth/me'); await barSays(page, 'You are offline'); };
async function ready(page) {
    for (let i = 0; i < 40; i += 1) {
        const ok = await page.evaluate(async () => !!navigator.serviceWorker.controller && !!(await (await caches.open('ub-pages')).match('/pos', { ignoreVary: true })));
        if (ok) return true;
        await page.waitForTimeout(500);
    }
    return false;
}

// ---------------------------------------------------------------- 1. ready after one sign-in, then offline
const till = await device();
const { page } = till;
await signIn(page, 'f1_cashier');
check('one sign-in makes the POS ready offline without opening it', await ready(page));
await page.waitForTimeout(1500);
const kept = await page.evaluate(async () => {
    const urls = [];
    for (const key of await caches.keys()) for (const r of await (await caches.open(key)).keys()) urls.push(new URL(r.url).pathname);
    return urls;
});
check('no API answer and no console page is cached', kept.length > 5 && !kept.some((u) => /^\/(api|platform)/.test(u)), kept.filter((u) => !u.startsWith('/build')).join());
const before = await salesTotal(page);

net.up = false;
await page.goto(`${BASE}/pos`);
check('POS opens with the connection cut', await tile(page, 'Fanta').waitFor({ timeout: 30000 }).then(() => true, () => false));
check('bar says offline', await barSays(page, 'You are offline'));
check('navigator.onLine was true all the time (no internet, not no Wi-Fi)', await page.evaluate(() => navigator.onLine));
const stockText = () => tile(page, 'Fanta').textContent();
const stock0 = await stockText();
await sellOffline(page);
check('waiting sale lowers the stock shown', (await stockText()) !== stock0, stock0);
await sellOffline(page, 'mobile_money');
await page.reload();
await tile(page, 'Fanta').waitFor({ timeout: 30000 });
check('reload offline keeps both sales', (await queued(page)).length === 2 && await barSays(page, '2 actions waiting'));
await sellOffline(page);
const three = await queued(page);
check('three sales wait with three different keys', three.length === 3 && new Set(three.map((i) => i.clientId)).size === 3);
check('nothing secret is stored', !/password|token|csrf/i.test(JSON.stringify(three)));

await tile(page, 'Fanta').click();
await page.locator('[data-pos-pay-amount]').first().fill('100');
await page.locator('[data-pos-charge]').click();
check('credit is refused offline', (await page.locator('[data-pos-order] [data-ub-form-error-text]').textContent()).includes('credit needs the connection'));
await page.locator('[data-pos-pay-amount]').first().fill('600');
await page.locator('[data-pos-pay-method]').first().selectOption('card');
await page.locator('[data-pos-charge]').click();
check('card is refused offline', (await page.locator('[data-pos-order] [data-ub-form-error-text]').textContent()).includes('Card and bank payments need the connection'));
check('refusals save nothing', (await queued(page)).length === 3);
await page.reload();
check('the open order survives a reload', await page.locator('[data-pos-lines] .ub-order-line').first().waitFor({ timeout: 30000 }).then(() => true, () => false));
await page.locator('[data-pos-clear]').click();
if (SHOTS) await page.screenshot({ path: `${SHOTS}/pos-offline.jpg`, type: 'jpeg', quality: 70 });

await page.goto(`${BASE}/sales`);
check('a page without a saved copy explains itself and links the POS', await page.getByRole('heading', { name: 'No connection' }).isVisible() && await page.locator('[data-ub-offline-link][href="/pos"]').waitFor({ state: 'visible' }).then(() => true, () => false));

// ---------------------------------------------------------------- 2. back online: exactly three
await page.goto(`${BASE}/pos`);
await barSays(page, 'You are offline');
net.up = true;
check('sent by itself when the connection is back', await barGone(page) && (await queued(page)).length === 0);
check('exactly three sales', (await salesTotal(page)) === before + 3, `${before} → ${await salesTotal(page)}`);
const newest = (await call(page, 'sales', { query: { per_page: 1 } })).body.data[0];
await page.goto(`${BASE}/sales/${newest.id}`);
await page.locator('[data-sale-body]').waitFor({ state: 'visible' });
const madeAt = await page.locator('dd[data-sale-offline]').textContent();
const kigali = new Intl.DateTimeFormat('en-GB', { timeZone: 'Africa/Kigali', day: '2-digit', month: 'short', year: 'numeric' }).format(new Date());
check('the sale shows when it was made offline', await page.locator('dd[data-sale-offline]').isVisible() && madeAt.startsWith(kigali), madeAt);

// ---------------------------------------------------------------- 3. lost answers
await openPos(page);
let count = await salesTotal(page);
net.lose = '/api/v1/sales';
await sellOffline(page); // online, the server saved it, the answer never came
check('lost answer: the sale waits on the device', (await queued(page)).length === 1);
net.up = true;
check('lost answer: cleared after sending', await barGone(page) && (await queued(page)).length === 0);
check('lost answer = one sale', (await salesTotal(page)) === count + 1, `${count} → ${await salesTotal(page)}`);

count = await salesTotal(page);
await cut(page);
await sellOffline(page);
net.lose = '/api/v1/sync/push';
net.pushes = 0;
net.up = true;
for (let i = 0; i < 60 && net.up; i += 1) await page.waitForTimeout(500); // the proxy drops after swallowing the answer
check('lost sync answer: still waiting', (await queued(page)).length === 1);
net.up = true;
check('lost sync answer: sent again and cleared', await barGone(page) && net.pushes >= 2, `pushes ${net.pushes}`);
check('lost sync answer = one sale', (await salesTotal(page)) === count + 1, `${count} → ${await salesTotal(page)}`);

// ---------------------------------------------------------------- 4. too many requests
count = await salesTotal(page);
await cut(page);
await sellOffline(page);
net.limit = 1;
net.up = true;
check('429: waits and then sends', await barGone(page) && (await salesTotal(page)) === count + 1);

// ---------------------------------------------------------------- 5. refused: the price changed
const boss = await device();
await signIn(boss.page, 'f1_manager');
const fanta = (await call(boss.page, 'pos/products', { query: { q: 'Fanta Orange 30cl', per_page: 5 } })).body.data[0];
const product = (await call(boss.page, `products/${fanta.id}`)).body.data;
const price = (value) => call(boss.page, `products/${fanta.id}`, { method: 'PUT', body: {
    name: product.name, category_id: product.category_id ?? product.category?.id, brand: product.brand ?? '', barcode: product.barcode ?? '', base_unit: product.base_unit,
    purchase_price: String(product.purchase_price), selling_price: value, min_stock: String(product.min_stock), status: product.status, units: [],
} });
count = await salesTotal(page);
await cut(page);
await sellOffline(page);
net.up = true; // the probe runs every 10 s: the manager is faster
const changed = await price('650');
check('(setup) manager changed the price', changed.ok, JSON.stringify(changed).slice(0, 200));
check('refused sale is announced', await barSays(page, 'refused by the server', 40000));
await page.locator('[data-ub-offline-review]').click();
const row = page.locator('[data-ub-offline-list] > li').first();
check('the reason and Send again are shown', (await row.locator('[data-field="reason"]').textContent()).length > 10 && await row.locator('[data-queue-retry]').isVisible(), await row.textContent());
check('a cashier cannot discard', await row.locator('[data-queue-discard]').isHidden() && (await row.textContent()).includes('Only the owner or a manager'));
check('a refused sale recorded nothing', (await salesTotal(page)) === count);
if (SHOTS) await page.screenshot({ path: `${SHOTS}/refused.jpg`, type: 'jpeg', quality: 70 });
const restored = await price('600');
check('(setup) price restored', restored.ok);
await row.locator('[data-queue-retry]').click();
check('Send again works once the cause is gone', await page.waitForFunction(() => !document.querySelector('[data-ub-offline-list] > li'), null, { timeout: 30000 }).then(() => true, () => false) && (await salesTotal(page)) === count + 1);
await page.locator('#ub-offline-items [data-ub-close]').first().click();

// ---------------------------------------------------------------- 6. the session ended meanwhile
await openPos(page);
count = await salesTotal(boss.page);
await cut(page);
await sellOffline(page);
await till.context.clearCookies();
net.up = true;
check('ended session asks to sign in again', await barSays(page, 'Sign in again to send', 40000) && await page.locator('[data-ub-offline-login]').isVisible());
check('nothing is lost meanwhile', (await queued(page)).length === 1);
const ended = page.locator('#ub-session-dialog');
if (await ended.isVisible()) await ended.locator('a').click(); else await page.locator('[data-ub-offline-login]').click();
await page.waitForURL(/\/login/);
await page.locator('input[name="login"]').fill('f1_cashier');
await page.locator('input[name="password"]').fill(PASSWORD);
await Promise.all([page.waitForURL(`${BASE}/pos`), page.getByRole('button', { name: 'Sign in' }).click()]);
check('signing in returns to the POS and sends it', await page.waitForTimeout(1500).then(() => barGone(page)) && (await salesTotal(boss.page)) === count + 1);

// ---------------------------------------------------------------- 7. sign-out with a waiting sale, another person
await openPos(page);
count = await salesTotal(boss.page);
await cut(page);
await sellOffline(page);
const signOut = async () => { await page.locator('#ub-user-btn').click(); await page.locator('[data-ub-logout]').click(); };
await signOut();
await page.locator('#ub-offline-signout').waitFor({ state: 'visible' });
check('sign-out warns about the waiting sale', (await page.locator('#ub-offline-signout-text').textContent()).startsWith('1 action saved on this device is not'));
if (SHOTS) await page.screenshot({ path: `${SHOTS}/signout.jpg`, type: 'jpeg', quality: 70 });
await page.locator('[data-ub-signout-stay]').click();
check('Stay signed in keeps the page', page.url() === `${BASE}/pos`);
await signOut();
await page.locator('[data-ub-signout-go]').click();
await page.getByRole('heading', { name: 'No connection' }).waitFor({ timeout: 30000 });
const left = await page.evaluate(async () => ({ pages: await caches.has('ub-pages') && (await (await caches.open('ub-pages')).keys()).length, order: sessionStorage.getItem('ub-pos-order') }));
check('offline sign-out removes the saved pages, keeps the sale', !left.pages && !left.order && (await queued(page)).length === 1, JSON.stringify(left));
await page.goto(`${BASE}/pos`);
check('after it the POS does not open offline', await page.getByRole('heading', { name: 'No connection' }).isVisible() && await page.locator('[data-ub-offline-link][href="/pos"]').isHidden());
net.up = true;
await page.goto(`${BASE}/`);
await page.waitForURL(/\/login/, { timeout: 30000 });
check('the first page online finishes the sign-out', (await page.evaluate(() => fetch('/api/v1/auth/me', { headers: { Accept: 'application/json' } }).then((r) => r.status))) === 401);

await signIn(page, 'f1_manager');
check('the next person sees whose sale waits', await barSays(page, '1 action of Grace Iradukunda waiting'));
await page.waitForTimeout(3000);
check('it is not sent under their name', (await queued(page)).length === 1 && (await salesTotal(page)) === count);
await signOut();
await page.waitForURL(/\/login/);
await signIn(page, 'f1_cashier');
check('it is sent when its seller signs in', await page.waitForTimeout(1500).then(() => barGone(page)) && (await salesTotal(page)) === count + 1);
const own = (await call(page, 'sales', { query: { per_page: 1 } })).body.data[0];
check('and carries the seller’s name', own.seller_name === 'Grace Iradukunda', own.seller_name);

// ---------------------------------------------------------------- 8. another bar, and a discard by the owner
const two = await device();
await signIn(two.page, 'f1_owner');
await ready(two.page);
await openPos(two.page);
count = await salesTotal(two.page);
await cut(two.page);
await sellOffline(two.page);
// The bar is switched while the page is still cut off (another tab did it): same person, other organization.
const direct = async (method, path, data) => {
    const xsrf = (await two.context.cookies()).find((c) => c.name === 'XSRF-TOKEN').value;
    const r = await two.context.request.fetch(`http://localhost:${TARGET}/api/v1/${path}`, { method, data, headers: { Accept: 'application/json', Origin: BASE, Referer: `${BASE}/`, 'X-XSRF-TOKEN': decodeURIComponent(xsrf) } });
    return { status: r.status(), body: await r.json().catch(() => null) };
};
const me = (await direct('GET', 'auth/me')).body;
const other = me.memberships.find((m) => m.organization.id !== me.organization.id);
const home = me.membership_id;
const switched = await direct('POST', 'auth/organization', { membership_id: other.membership_id ?? other.id });
check('(setup) the other bar is open now', switched.status === 200, JSON.stringify(switched).slice(0, 200));
net.up = true;
await two.page.waitForTimeout(12000);
check('a sale of one bar is never sent while another bar is open', (await queued(two.page)).length === 1);
await two.page.goto(`${BASE}/`);
check('the other bar sees only that something waits', await barSays(two.page, 'of another bar waiting') && await two.page.locator('[data-ub-offline-review]').isHidden());
await call(two.page, 'auth/organization', { method: 'POST', body: { membership_id: home } });
await two.page.goto(`${BASE}/`);
check('back in its own bar it is sent once', await two.page.waitForTimeout(1500).then(() => barGone(two.page)) && (await salesTotal(two.page)) === count + 1);

await openPos(two.page);
count = await salesTotal(two.page);
await cut(two.page);
await sellOffline(two.page);
net.up = true;
await price('650');
await barSays(two.page, 'refused by the server', 40000);
await price('600');
await two.page.locator('[data-ub-offline-review]').click();
await two.page.locator('[data-queue-discard]').first().click();
check('discard asks again', await two.page.locator('[data-queue-confirm]').first().isVisible() && (await queued(two.page)).length === 1);
await two.page.locator('[data-queue-confirm]').first().click();
await two.page.waitForFunction(() => !document.querySelector('[data-ub-offline-none]').hidden);
check('the owner can discard a refused sale; nothing recorded', (await queued(two.page)).length === 0 && (await salesTotal(two.page)) === count);

// ---------------------------------------------------------------- 9. keyboard, offline
await openPos(page);
await cut(page);
await page.locator('[data-pos-search]').focus();
await page.keyboard.type('fanta');
await page.keyboard.press('Enter');
await page.locator('[data-pos-charge]').focus();
await page.keyboard.press('Enter');
await page.locator('#pos-kept').waitFor({ state: 'visible' });
check('kbd: an offline sale by keyboard', await page.evaluate(() => !!document.activeElement.closest('#pos-kept')));
await page.keyboard.press('Escape');
// The dialog's close event moves the focus a few milliseconds after the key.
check('kbd: Escape closes it and returns to the search', await page.waitForFunction(() => document.activeElement.matches('[data-pos-search]'), null, { timeout: 2000 }).then(() => true, () => false));

// ---------------------------------------------------------------- 10. matrix, still offline with one sale waiting
let bad = 0;
let cells = 0;
for (const theme of ['light', 'dark']) {
    await page.emulateMedia({ colorScheme: theme });
    for (const [name, path] of [['pos', '/pos'], ['no-connection', '/sales']]) {
        for (const width of WIDTHS) {
            await page.setViewportSize({ width, height: 900 });
            await page.goto(BASE + path);
            if (name === 'pos') { await tile(page, 'Fanta').waitFor({ timeout: 30000 }); await barSays(page, '1 action waiting'); }
            const layout = await page.evaluate(() => {
                const w = document.documentElement.clientWidth;
                const bar_ = document.querySelector('[data-ub-offline]');
                return { over: document.documentElement.scrollWidth > w, theme: document.documentElement.dataset.theme, bar: !bar_ || bar_.getBoundingClientRect().right <= w + 1 };
            });
            const axe = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
            const serious = axe.violations.filter((v) => ['serious', 'critical'].includes(v.impact));
            cells += 1;
            if (layout.over || !layout.bar || layout.theme !== theme || serious.length) { bad += 1; console.log('  matrix', name, theme, width, JSON.stringify(layout), serious.map((v) => `${v.id} ${v.nodes[0].target}`).join('; ')); }
            if (SHOTS && [375, 768, 1440].includes(width)) await page.screenshot({ path: `${SHOTS}/${name}-${width}-${theme}.jpg`, type: 'jpeg', quality: 70 });
        }
    }
}
check(`matrix: ${cells - bad} of ${cells} without overflow or serious axe findings`, bad === 0);
await page.setViewportSize({ width: 1280, height: 900 });
await page.goto(`${BASE}/pos`);
net.up = true;
check('the last sale is sent', await barSays(page, 'You are offline').then(() => barGone(page)) && (await queued(page)).length === 0);
for (const [who, p] of [['till', page], ['manager', boss.page], ['owner', two.page]]) check(`no script or CSP errors (${who})`, p.errors.length === 0, p.errors.slice(0, 3).join(' | '));

const failed = checks.filter((c) => !c.ok).length;
console.log(`\n${checks.length - failed} passed, ${failed} failed`);
await browser.close();
proxy.closeAllConnections?.();
proxy.close();
process.exit(failed ? 1 : 0);
