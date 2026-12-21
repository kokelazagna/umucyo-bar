// F7b browser checks (D-132): tables, waiter orders, tab payments and expenses with the connection really
// cut, through the same kind of proxy as f7a-offline.mjs (drops connections, loses answers; navigator.onLine
// stays true, like Wi-Fi without internet).
//
//   1. server:   DB_DATABASE=umucyo_f1_browser_test APP_ENV=local APP_URL=http://localhost:8012
//              SANCTUM_STATEFUL_DOMAINS=localhost:8012 php artisan serve --port=8002 --no-reload
//   2. node tests/Browser/f7b-offline.mjs [server-port=8002] [screenshot-dir]
//
// Needs the accounts of f1-seed.php and the floor of f2b-tables.mjs, with f1_waiter on one table (SOFA).
// Resets products and stock with f2a-pos-sales.mjs --seed-only and frees its tables first.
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
const net = { up: true, lose: null };
const proxy = http.createServer((req, res) => {
    if (!net.up) { req.socket.destroy(); return; }
    const forward = http.request({ host: '127.0.0.1', port: TARGET, method: req.method, path: req.url, headers: req.headers }, (answer) => {
        if (net.lose && req.method === 'POST' && net.lose.test(req.url)) { // the server acted, nobody hears it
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
const sleep = (ms) => new Promise((r) => { setTimeout(r, ms); });
const until = async (test, timeout = 40000) => { for (const end = Date.now() + timeout; Date.now() < end; await sleep(300)) { if (await test()) return true; } return false; };

async function device() {
    const context = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    const page = await context.newPage();
    page.errors = [];
    page.traffic = [];
    context.on('request', (r) => { if (r.url().includes('/api/v1/') && !r.url().includes('/sync/')) page.traffic.push(Date.now()); });
    page.on('console', (m) => { if (m.type() === 'error' && !/Failed to load resource|net::ERR_/.test(m.text())) page.errors.push(m.text()); });
    page.on('pageerror', (e) => page.errors.push(String(e)));
    return page;
}
/** The API allows 60 requests a minute per user; staff are slower than this script. */
const calm = (page, need = 25) => until(() => { page.traffic = page.traffic.filter((t) => t > Date.now() - 60000); return page.traffic.length + need <= 55; }, 65000);
async function signIn(page, username) {
    await page.goto(`${BASE}/login`);
    await page.locator('input[name="login"]').fill(username);
    await page.locator('input[name="password"]').fill(PASSWORD);
    await Promise.all([page.waitForURL((u) => !u.pathname.startsWith('/login')), page.getByRole('button', { name: 'Sign in' }).click()]);
}
/** The API straight from the server, whatever the proxy does: another device with a working connection. */
async function direct(page, path, { method = 'GET', body } = {}) {
    for (let i = 0; ; i += 1) {
        const xsrf = (await page.context().cookies()).find((c) => c.name === 'XSRF-TOKEN').value;
        const r = await page.context().request.fetch(`http://localhost:${TARGET}/api/v1/${path}`, { method, data: body, headers: { Accept: 'application/json', Origin: BASE, Referer: `${BASE}/`, 'X-XSRF-TOKEN': decodeURIComponent(xsrf) } });
        const json = await r.json().catch(() => null);
        if (r.status() !== 429 || i > 12) { if (!r.ok()) return { failed: r.status(), message: json?.message, ...json }; return json; }
        await sleep(6000);
    }
}
const key = () => `f7b-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
const barSays = (page, text, timeout = 30000) => page.waitForFunction((t) => {
    const el = document.querySelector('[data-ub-offline]');
    return el && !el.hidden && el.textContent.includes(t);
}, text, { timeout }).then(() => true, () => false);
const barGone = (page) => page.waitForFunction(() => document.querySelector('[data-ub-offline]')?.hidden, null, { timeout: 40000 }).then(() => true, () => false);
const queued = (page) => page.evaluate(() => new Promise((resolve) => {
    const open = indexedDB.open('umucyo_offline');
    open.onsuccess = () => { const r = open.result.transaction('queue').objectStore('queue').getAll(); r.onsuccess = () => { open.result.close(); resolve(r.result); }; };
}));
const cut = async (page) => { net.up = false; await page.evaluate(() => window.ub.api('auth/me').catch(() => {})); await barSays(page, 'You are offline'); };
const back = async (page) => { net.up = true; return await barGone(page) && (await queued(page)).length === 0; };
const ready = (page, path) => until(() => page.evaluate(async (p) => !!navigator.serviceWorker.controller && !!(await (await caches.open('ub-pages')).match(p, { ignoreVary: true })), path), 25000);
const floorKept = (page) => until(() => page.evaluate(() => new Promise((resolve) => {
    const open = indexedDB.open('umucyo_offline');
    open.onsuccess = () => { const r = open.result.transaction('saved').objectStore('saved').get('floor'); r.onsuccess = () => { open.result.close(); resolve(!!r.result); }; };
})), 25000);
const tile = (page, name) => page.locator('[data-pos-tiles] .ub-product-tile', { hasText: name });
const floorTile = (page, code) => page.locator(`[data-ub-floor] [data-table="${code}"]`);
const text = (page, selector) => page.locator(selector).textContent();
const openFloor = async (page) => { await page.goto(`${BASE}/tables`); await page.locator('[data-ub-floor] .ub-table-tile').first().waitFor({ timeout: 30000 }); };
const waitTab = async (page) => {
    await tile(page, 'Fanta').waitFor({ timeout: 30000 });
    await page.waitForFunction(() => document.querySelector('[data-tab-code]')?.textContent !== '…', null, { timeout: 30000 });
};
const openTab = async (page, id) => { await page.goto(`${BASE}/tables/tabs/${id}`); await waitTab(page); };
const draftCount = (page, n) => page.waitForFunction((v) => document.querySelector('[data-tab-draft-count]').textContent === String(v), n, { timeout: 20000 }).then(() => true, () => false);
const alertText = (page) => text(page, '[data-tab-panel] .ub-order__pay [data-ub-form-error-text]');
const shot = async (page, name) => { if (SHOTS) await page.screenshot({ path: `${SHOTS}/${name}.jpg`, type: 'jpeg', quality: 70 }); };

// ---------------------------------------------------------------- setup: free tables, tabs opened before the outage
const boss = await device();
await signIn(boss, 'f1_manager');
const floor = async () => (await direct(boss, 'tables')).data;
const row = async (code) => (await floor()).find((t) => t.code === code);
const CODES = ['T-01', 'T-02', 'T-03', 'I-01', 'SOFA'];
for (const t of (await floor()).filter((x) => x.session_id && CODES.includes(x.code))) {
    const id = t.session_id;
    await direct(boss, `table-sessions/${id}/items`, { method: 'DELETE' });
    const tab = (await direct(boss, `table-sessions/${id}`)).data;
    const left = tab.sale ? Number(tab.sale.total_amount) - Number(tab.sale.amount_paid) : 0;
    const done = left > 0 ? await direct(boss, `table-sessions/${id}/settle`, { method: 'POST', body: { client_id: key(), payments: [{ method: 'mobile_money', amount: String(left), reference: 'RESET' }] } })
        : await direct(boss, `table-sessions/${id}/close`, { method: 'POST' });
    if (done.failed) throw new Error(`reset ${t.code}: ${done.message}`);
}
const fanta = (await direct(boss, 'pos/products?q=Fanta%20Orange%2030cl&per_page=5')).data[0];
const unit = fanta.units.find((u) => u.factor === 1);
const price = Number(unit.price);
const stockNow = async () => (await direct(boss, 'pos/products?q=Fanta%20Orange%2030cl&per_page=5')).data[0].stock;
const order = async (code, quantity) => (await direct(boss, 'tables/orders', { method: 'POST', body: { client_id: key(), table_id: (await row(code)).id, items: [{ product_id: fanta.id, unit_id: unit.id, quantity }] } })).data;
const draft = async (code, quantity) => {
    const id = (await direct(boss, 'table-sessions', { method: 'POST', body: { table_id: (await row(code)).id, waiter_id: 0 } })).data.id;
    await direct(boss, `table-sessions/${id}/items`, { method: 'POST', body: { product_id: fanta.id, unit_id: unit.id, quantity } });
    return id;
};
const tabOf = async (id) => (await direct(boss, `table-sessions/${id}`)).data;
const saleOf = async (id) => (await direct(boss, `sales/${id}`)).data;

// ---------------------------------------------------------------- 1. the waiter
const waiter = await device();
await signIn(waiter, 'f1_waiter');
check('one sign-in keeps the waiter’s three pages', await ready(waiter, '/tables') && await ready(waiter, '/tables/order') && await ready(waiter, '/tables/tabs') && await floorKept(waiter));
await sleep(1500);
const paths = await waiter.evaluate(async () => (await (await caches.open('ub-pages')).keys()).map((r) => new URL(r.url).pathname).sort());
check('only pages of their role are kept', paths.join() === '/tables,/tables/order,/tables/tabs', paths.join());
let stock = await stockNow();
net.up = false;
await waiter.goto(`${BASE}/tables/order`);
check('Take an order opens with the connection cut', await tile(waiter, 'Fanta').waitFor({ timeout: 30000 }).then(() => true, () => false));
await barSays(waiter, 'You are offline');
check('the page says what works', await waiter.locator('[data-order-offline]').isVisible() && (await text(waiter, '[data-ub-offline]')).includes('Orders are saved on this device'));
const only = await waiter.waitForFunction(() => document.querySelector('[data-order-table]').value, null, { timeout: 30000 }).then(() => text(waiter, '[data-order-table] option:checked'));
check('their table is known offline', only.startsWith('SOFA'), only);
await tile(waiter, 'Fanta').click();
await waiter.reload();
check('the round survives a reload', await waiter.locator('[data-order-lines] .ub-order-line').waitFor({ timeout: 30000 }).then(() => true, () => false));
await waiter.locator('[data-order-lines] [data-order-step="1"]').click();
await waiter.waitForFunction(() => document.querySelector('[data-order-table]').value);
await waiter.locator('[data-order-send]').click();
check('the order is saved on the device', await until(async () => (await queued(waiter)).length === 1) && await waiter.locator('[data-order-empty]').isVisible());
await shot(waiter, 'order-offline');
await openFloor(waiter);
check('the floor shows the waiting order', (await text(waiter, '[data-ub-floor] [data-table="SOFA"]')).includes('Order waiting'), await text(waiter, '[data-ub-floor] [data-table="SOFA"]'));
check('nothing reached the server', (await stockNow()) === stock && !(await row('SOFA')).session_id);
check('sent by itself when the connection is back', await back(waiter));
let sofa = await row('SOFA');
check('one tab, two bottles, the waiter’s name', !!sofa.session_id && Number(sofa.sale_total) === 2 * price && (await stockNow()) === stock - 2 && sofa.waiter_name === 'Claudine Mukamana', JSON.stringify([sofa.sale_total, sofa.waiter_name]));

await waiter.goto(`${BASE}/tables/order`);
await tile(waiter, 'Fanta').click();
net.lose = /^\/api\/v1\/tables\/orders/;
await waiter.waitForFunction(() => document.querySelector('[data-order-table]').value);
await waiter.locator('[data-order-send]').click();
check('lost answer: the order waits here', await until(async () => (await queued(waiter)).length === 1));
check('lost answer = served once', await back(waiter) && Number((await row('SOFA')).sale_total) === 3 * price, (await row('SOFA')).sale_total);

// ---------------------------------------------------------------- 2. the cashier: tabs open before the outage
const one = await order('T-01', 1);         // served, never opened on this device
const two = await draft('T-02', 2);         // a round being taken
const till = await device();
await signIn(till, 'f1_cashier');
await ready(till, '/tables/tabs');
await openTab(till, two);
await openFloor(till);
await sleep(800);
stock = await stockNow();
net.up = false;
await openFloor(till);
check('the floor opens offline and says so', await barSays(till, 'You are offline') && await till.locator('[data-floor-offline]').isVisible());
await shot(till, 'floor-offline');
await floorTile(till, 'T-01').click();
await waitTab(till);
check('a tab never opened here shows its amount and says lines are missing', (await text(till, '[data-tab-due]')).includes(price.toLocaleString('en-US')) && await till.locator('[data-tab-stale]').isVisible(), await text(till, '[data-tab-due]'));
await tile(till, 'Fanta').click();
await tile(till, 'Fanta').click();
check('a round is taken offline', await draftCount(till, 2));
await till.reload();
await waitTab(till);
check('the round survives a reload', await draftCount(till, 2));
const payment = (i = 0) => ({ amount: till.locator('[data-pos-pay-amount]').nth(i), method: till.locator('[data-pos-pay-method]').nth(i), ref: till.locator('[data-pos-pay-ref]').nth(i) });
await till.locator('[data-tab-pay]').click();
check('full payment is refused while a round is not sent', (await alertText(till)).includes('A round is not sent yet'), await alertText(till));
await till.locator('[data-tab-serve]').click();
await draftCount(till, 0);
check('the sent round is on the bill as not sent yet', (await text(till, '[data-tab-bill]')).includes('not sent yet') && (await text(till, '[data-tab-due]')).includes((3 * price).toLocaleString('en-US')), await text(till, '[data-tab-due]'));
await payment().method.selectOption('card');
await till.locator('[data-tab-pay]').click();
check('card is refused offline', (await alertText(till)).includes('Card and bank payments need the connection'));
await payment().method.selectOption('mobile_money');
await till.locator('[data-tab-pay]').click();
check('Mobile Money needs its reference', (await alertText(till)).includes('Mobile Money reference'));
check('refusals save nothing', (await queued(till)).length === 1);
await payment().method.selectOption('cash');
await till.locator('[data-tab-pay]').click();
check('cash is saved on the device', await till.locator('#tab-kept').waitFor({ state: 'visible', timeout: 15000 }).then(() => true, () => false));
await shot(till, 'tab-paid-offline');
await till.locator('#tab-kept').getByRole('button', { name: 'Back to the tab' }).click();
check('the tab is closed here', await till.locator('[data-tab-closed]').isVisible() && (await text(till, '[data-tab-closed-text]')).includes('paid on this device'));
await openFloor(till);
check('the floor shows the table free again', (await text(till, '[data-ub-floor] [data-table="T-01"]')).includes('Paid on this device'));
await floorTile(till, 'T-01').click();
await till.waitForURL(/\/tables\/order\?table=/);
await tile(till, 'Fanta').waitFor({ timeout: 30000 });
await till.waitForFunction(() => document.querySelector('[data-order-table]').value, null, { timeout: 30000 });
await tile(till, 'Fanta').click();
await till.locator('[data-order-send]').click();
check('new guests at that table: a third action waits', await until(async () => (await queued(till)).length === 3));

await openTab(till, two);
check('the round being taken is here', await draftCount(till, 2));
await till.locator('[data-tab-drafts] [data-tab-step="1"]').first().click();
await draftCount(till, 3);
await till.locator('[data-tab-serve]').click();
await draftCount(till, 0);
await payment().method.selectOption('mobile_money');
await payment().amount.fill(String(price));
await payment().ref.fill('MM-F7B');
await till.locator('[data-tab-pay]').click();
await till.locator('#tab-kept').waitFor({ state: 'visible', timeout: 15000 });
check('a part payment leaves the rest open', (await text(till, '[data-tab-kept="due"]')).includes((2 * price).toLocaleString('en-US')));
await till.locator('#tab-kept').getByRole('button', { name: 'Back to the tab' }).click();
await shot(till, 'tab-offline');
check('five actions wait, five keys', new Set((await queued(till)).map((i) => i.clientId)).size === 5);
check('still nothing on the server', (await stockNow()) === stock);

check('everything is sent', await back(till), await text(till, '[data-ub-offline]'));
const paid = await saleOf(one.sale_id);
check('the first bill is paid in full, with its offline time', paid.status === 'completed' && Number(paid.total_amount) === 3 * price && Number(paid.amount_paid) === 3 * price && !!paid.made_offline_at, JSON.stringify([paid.status, paid.total_amount, paid.made_offline_at]));
const fresh = await row('T-01');
check('the new guests have their own bill', fresh.session_id && fresh.session_id !== one.session_id && Number(fresh.sale_total) === price);
let second = await tabOf(two);
check('the round of T-02 was billed once, part paid', Number(second.sale.total_amount) === 3 * price && Number(second.sale.amount_paid) === price && second.draft_items.length === 0, JSON.stringify([second.sale?.total_amount, second.sale?.amount_paid]));
check('stock moved once', (await stockNow()) === stock - 6, `${stock} → ${await stockNow()}`);

// ---------------------------------------------------------------- 3. lost answers on a tab
await calm(till);
await openTab(till, two);
net.lose = new RegExp(`^/api/v1/table-sessions/${two}/items`);
await tile(till, 'Fanta').click();
check('lost add: the line stays in the round', await draftCount(till, 1));
await till.locator('[data-tab-serve]').click();
check('lost add = one bottle', await until(async () => (await queued(till)).length === 1) && await back(till) && Number((await tabOf(two)).sale.total_amount) === 4 * price, JSON.stringify((await queued(till)).map((i) => i.reason)));

await openTab(till, two);
await tile(till, 'Fanta').click();
await draftCount(till, 1);
await sleep(800);
net.lose = new RegExp(`^/api/v1/table-sessions/${two}/serve`);
await till.locator('[data-tab-serve]').click();
check('lost serve: the round waits here', await until(async () => (await queued(till)).length === 1));
second = await back(till) && await tabOf(two);
check('lost serve = billed once', second && Number(second.sale.total_amount) === 5 * price, JSON.stringify(second?.sale?.total_amount));

await calm(till);
await openTab(till, two);
await payment().method.selectOption('mobile_money');
await payment().amount.fill(String(price));
await payment().ref.fill('MM-LOST');
net.lose = new RegExp(`^/api/v1/table-sessions/${two}/settle`);
await till.locator('[data-tab-pay]').click();
check('lost payment: it waits here', await till.locator('#tab-kept').waitFor({ state: 'visible', timeout: 30000 }).then(() => true, () => false));
await till.locator('#tab-kept [data-ub-close]').first().click();
check('lost payment = paid once', await back(till) && Number((await tabOf(two)).sale.amount_paid) === 2 * price, (await tabOf(two)).sale.amount_paid);

// ---------------------------------------------------------------- 4. the tab was closed by somebody else meanwhile
const three = await order('T-03', 1);
await calm(till);
await openTab(till, three.session_id);
await cut(till);
await tile(till, 'Fanta').click();
await draftCount(till, 1);
await till.locator('[data-tab-serve]').click();
await until(async () => (await queued(till)).length === 1);
await direct(boss, `table-sessions/${three.session_id}/settle`, { method: 'POST', body: { client_id: key(), payments: [{ method: 'mobile_money', amount: String(price), reference: 'OTHER' }] } });
await order('T-03', 2);
net.up = true;
check('an order for a tab that is gone is refused, not put on the new bill', await barSays(till, 'refused by the server', 40000) && Number((await row('T-03')).sale_total) === 2 * price);
await till.locator('[data-ub-offline-review]').click();
const item = till.locator('[data-ub-offline-list] > li').first();
check('the list says why and what to do', (await item.textContent()).includes('was closed, moved or merged') && (await item.textContent()).includes('not on any bill'), await item.textContent());
check('a cashier cannot discard it', await item.locator('[data-queue-discard]').isHidden());
await shot(till, 'order-refused');
await till.locator('#ub-offline-items [data-ub-close]').first().click();

// ---------------------------------------------------------------- 5. the manager: expenses and closing the cash session
await calm(boss);
check('the manager keeps the five pages', await ready(boss, '/expenses') && await ready(boss, '/pos'));
const spent = async () => (await direct(boss, 'expenses?per_page=1')).meta.total;
let count = await spent();
const openExpense = async () => { await boss.locator('[data-expense-new]').click(); await boss.locator('#expense-new').waitFor({ state: 'visible' }); };
const fillExpense = async (amount, method, note) => {
    await boss.waitForFunction(() => document.querySelector('[data-expense-category-select]').options.length > 2, null, { timeout: 30000 });
    await boss.locator('#expense-category').selectOption({ index: 1 });
    await boss.locator('#expense-description').fill(note);
    await boss.locator('#expense-amount').fill(String(amount));
    await boss.locator('#expense-method').selectOption(method);
    await boss.locator('#expense-new [type="submit"]').click();
};
await boss.goto(`${BASE}/expenses`);
await boss.waitForFunction(() => document.querySelector('[data-expense-category-select]').options.length > 2);
await openExpense();
await boss.locator('#expense-category').selectOption({ index: 1 });
const [chosen] = await Promise.all([boss.locator('#expense-category').inputValue(), boss.waitForResponse((r) => r.url().includes('/api/v1/expense-categories')), boss.evaluate(() => document.dispatchEvent(new CustomEvent('ub:offline-sent')))]);
await boss.waitForTimeout(500);
check('the chosen category stays when the lists load again', chosen !== '' && await boss.locator('#expense-category').inputValue() === chosen);
await boss.keyboard.press('Escape');
await boss.locator('#expense-new').waitFor({ state: 'hidden' });
net.up = false; // the page does not know yet
await openExpense();
await fillExpense(500, 'bank', 'Offline test');
check('a bank expense is refused offline', await until(async () => (await boss.locator('#expense-new [data-ub-form-error-text]').textContent()).includes('need the connection'), 15000));
await boss.locator('#expense-method').selectOption('cash');
await boss.locator('#expense-new [type="submit"]').click();
check('a cash expense is saved on the device', await boss.locator('#expense-new').waitFor({ state: 'hidden', timeout: 15000 }).then(() => true, () => false) && (await queued(boss)).length === 1);
await boss.goto(`${BASE}/expenses`);
check('Expenses opens offline', await boss.locator('[data-expense-offline]').waitFor({ state: 'visible', timeout: 30000 }).then(() => true, () => false));
await shot(boss, 'expenses-offline');
await openExpense();
await fillExpense(300, 'mobile_money', 'Offline test two');
await boss.locator('#expense-new').waitFor({ state: 'hidden', timeout: 15000 });
check('two expenses sent once each', await back(boss) && (await spent()) === count + 2, `${count} → ${await spent()}`);

count = await spent();
await boss.goto(`${BASE}/expenses`);
await openExpense();
net.lose = /^\/api\/v1\/expenses/;
await fillExpense(250, 'mobile_money', 'Answer lost');
check('lost expense: not saved here, the page says check the list', await until(async () => (await boss.locator('#expense-new [data-ub-form-error-text]').textContent()).includes('The answer was lost'), 15000) && (await queued(boss)).length === 0);
await boss.locator('#expense-new [type="submit"]').click();
check('pressing again offline does not record it twice', await until(async () => (await boss.locator('#expense-new [data-ub-form-error-text]').textContent()).includes('may be recorded already'), 15000) && (await queued(boss)).length === 0);
net.up = true;
check('lost expense = one expense', await barGone(boss) && (await spent()) === count + 1);

await calm(boss);
await boss.goto(`${BASE}/expenses`);
await boss.waitForFunction(() => document.querySelector('[data-expense-category-select]').options.length > 2);
await cut(boss);
await openExpense();
await fillExpense(99000000, 'cash', 'More than the drawer');
await boss.locator('#expense-new').waitFor({ state: 'hidden', timeout: 15000 }).catch(async (error) => { console.log(`The expense stayed open: ${await text(boss, '#expense-new [data-ub-form-error-text]')}`); throw error; });
net.up = true;
check('more cash than the drawer holds is refused by the server', await barSays(boss, 'refused by the server', 40000));
await calm(boss);
await boss.goto(`${BASE}/cash`);
await boss.locator('[data-cash-dialog][data-ub-open="cash-close"]').click();
check('closing the cash session warns about it', await boss.locator('[data-cash-waiting]').waitFor({ state: 'visible', timeout: 15000 }).then(() => true, () => false) && (await text(boss, '[data-cash-waiting-text]')).includes('the count will not match'), await text(boss, '[data-cash-waiting-text]'));
await shot(boss, 'cash-close');
await boss.locator('#cash-close [data-ub-close]').last().click();
await boss.locator('[data-ub-offline-review]').click();
await boss.locator('[data-queue-discard]').first().click();
await boss.locator('[data-queue-confirm]').first().click();
await boss.waitForFunction(() => !document.querySelector('[data-ub-offline-none]').hidden);
await boss.locator('#ub-offline-items [data-ub-close]').first().click();
await boss.locator('[data-cash-dialog][data-ub-open="cash-close"]').click();
check('without waiting work there is no warning', await boss.locator('[data-cash-waiting]').isHidden());
await boss.locator('#cash-close [data-ub-close]').last().click();

// ---------------------------------------------------------------- 6. keyboard on an offline tab
await calm(boss);
await openTab(boss, two);
check('the manager’s tab actions are on online', await boss.locator('[data-ub-open="tab-transfer"]').isEnabled());
await cut(boss);
check('and off without the connection', await boss.locator('[data-ub-open="tab-transfer"]').isDisabled() && await boss.locator('[data-tab-void]').first().isDisabled());
await boss.locator('[data-pos-search]').focus();
await boss.keyboard.type('fanta');
await boss.keyboard.press('Enter');
await draftCount(boss, 1);
await boss.locator('[data-tab-serve]').focus();
await boss.keyboard.press('Enter');
check('kbd: a round taken and sent by keyboard', await until(async () => (await queued(boss)).length === 1, 10000));

// ---------------------------------------------------------------- 7. matrix, offline with an order waiting
let bad = 0;
let cells = 0;
for (const theme of ['light', 'dark']) {
    await boss.emulateMedia({ colorScheme: theme });
    for (const [name, path, wait] of [['floor', '/tables', '[data-ub-floor] .ub-table-tile'], ['order', '/tables/order', '[data-pos-tiles] .ub-product-tile'], ['tab', `/tables/tabs/${two}`, '[data-tab-bill] .ub-bill__line'], ['expenses', '/expenses', '[data-expense-offline]']]) {
        for (const width of WIDTHS) {
            await boss.setViewportSize({ width, height: 900 });
            await boss.goto(BASE + path);
            await boss.locator(wait).first().waitFor({ state: 'visible', timeout: 30000 });
            await barSays(boss, '1 action waiting');
            const layout = await boss.evaluate(() => {
                const w = document.documentElement.clientWidth;
                return { over: document.documentElement.scrollWidth > w, theme: document.documentElement.dataset.theme, bar: document.querySelector('[data-ub-offline]').getBoundingClientRect().right <= w + 1 };
            });
            const axe = await new AxeBuilder({ page: boss }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
            const serious = axe.violations.filter((v) => ['serious', 'critical'].includes(v.impact));
            cells += 1;
            if (layout.over || !layout.bar || layout.theme !== theme || serious.length) { bad += 1; console.log('  matrix', name, theme, width, JSON.stringify(layout), serious.map((v) => `${v.id} ${v.nodes[0].target}`).join('; ')); }
            if ([375, 768, 1440].includes(width)) await shot(boss, `${name}-${width}-${theme}`);
        }
    }
}
check(`matrix: ${cells - bad} of ${cells} without overflow or serious axe findings`, bad === 0);
await boss.setViewportSize({ width: 1280, height: 900 });
await boss.goto(`${BASE}/tables`);
await barSays(boss, 'You are offline');
check('the last order is sent', await back(boss));
for (const [who, p] of [['waiter', waiter], ['cashier', till], ['manager', boss]]) check(`no script or CSP errors (${who})`, p.errors.length === 0, p.errors.slice(0, 3).join(' | '));

const failed = checks.filter((c) => !c.ok).length;
console.log(`\n${checks.length - failed} passed, ${failed} failed`);
await browser.close();
proxy.closeAllConnections?.();
proxy.close();
process.exit(failed ? 1 : 0);
