// F2b browser checks (D-068) against a server on the THROWAWAY database umucyo_f1_browser_test
// (accounts from f1-seed.php). Never point it at umucyo_dev or real data.
//
//   node tests/Browser/f2b-tables.mjs http://localhost:8001 [screenshot-dir]
//
// 0. Seed: the F2a seed (products, stock targets, customers, open cash session) by running
//    f2a-pos-sales.mjs --seed-only, then the floor through the real /api/v1 as the test owner:
//    areas "Terrace (test)" and "Inside (test)", tables T-01..T-03, I-01, I-02 and an inactive I-09.
//    Open tabs on these tables are settled or closed first, so every run starts from a free floor.
// 1. Flows: floor and filters, open a tab with a waiter, draft round (no stock taken), quantities,
//    serve (stock taken once), partial payment, second round, a lost answer kept and sent again = one payment (F7b),
//    split settle closes the tab, debtor credit closes the tab, close an empty tab, refusals
//    (drafts pending, more than in stock), manager void (reason), transfer, merge and discount,
//    roles (cashier sees no manager actions, stock manager 403).
// 2. Matrix: axe + overflow + console/CSP errors on /tables and a tab (8 widths × 2 themes).
// 3. Keyboard: floor tile → dialog → open; tile Enter adds to the round; Serve by keyboard.
import { chromium } from '@playwright/test';
import { AxeBuilder } from '@axe-core/playwright';
import { mkdirSync, writeFileSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const BASE = process.argv[2] || 'http://localhost:8001';
const SHOTS = process.argv[3] && !process.argv[3].startsWith('--') ? process.argv[3] : null;
const PASSWORD = 'Browser-Test-1'; // local test value from f1-seed.php
const WIDTHS = [320, 375, 390, 768, 1024, 1280, 1440, 1920];
const THEMES = ['light', 'dark'];
const SHOT_WIDTHS = new Set([375, 768, 1440]);
const AREAS = [{ name: 'Terrace (test)', sort_order: 1 }, { name: 'Inside (test)', sort_order: 2 }];
const TABLES = [
    { code: 'T-01', area: 'Terrace (test)', capacity: 4 }, { code: 'T-02', area: 'Terrace (test)', capacity: 4 },
    { code: 'T-03', area: 'Terrace (test)', capacity: 2 }, { code: 'I-01', area: 'Inside (test)', capacity: 6 },
    { code: 'I-02', area: 'Inside (test)', capacity: 6 }, { code: 'I-09', area: 'Inside (test)', capacity: 2, active: false },
];

execFileSync(process.execPath, [fileURLToPath(new URL('./f2a-pos-sales.mjs', import.meta.url)), BASE, '--seed-only'], { stdio: 'inherit' });

const browser = await chromium.launch();
const checks = [];
const check = (name, ok, detail = '') => { checks.push({ name, ok: !!ok, detail: String(detail ?? '') }); };
if (SHOTS) mkdirSync(SHOTS, { recursive: true });

// The API allows 60 requests a minute per user (AppServiceProvider 'api' limiter). Staff work far
// slower than this script, so it paces itself per user to stay under 55 a minute.
const traffic = new Map();
async function budget(page, need = 4) {
    const list = traffic.get(page.user) || [];
    for (;;) {
        const now = Date.now();
        while (list.length && list[0] < now - 60000) list.shift();
        if (list.length + need <= 55) return;
        await page.waitForTimeout(list[0] + 60000 - now + 100);
    }
}

async function session(username, options = {}, as = username) {
    const context = await browser.newContext({ viewport: { width: 1280, height: 900 }, ...options });
    const page = await context.newPage();
    page.user = as;
    if (!traffic.has(as)) traffic.set(as, []);
    context.on('request', (r) => { if (r.url().includes('/api/v1/')) traffic.get(as).push(Date.now()); });
    page.errors = [];
    page.on('console', (m) => {
        // 429: this script acts far faster than staff and meets the 60/min API limit (open item in the F2b report).
        if (m.type() !== 'error' || /status of (401|403|404|409|419|422|429)/.test(m.text())) return;
        if (page.expectNetErrors && /net::ERR_FAILED/.test(m.text())) return; // deliberate abort step
        page.errors.push(m.text());
    });
    page.on('pageerror', (e) => page.errors.push(String(e)));
    if (username) {
        await page.goto(`${BASE}/login`);
        await page.locator('input[name="login"]').fill(username);
        await page.locator('input[name="password"]').fill(PASSWORD);
        await Promise.all([page.waitForURL((u) => !u.pathname.startsWith('/login')), page.getByRole('button', { name: 'Sign in' }).click()]);
    }
    return { context, page };
}

/** Call /api/v1 from inside the signed-in page (session cookie + XSRF, exactly like the frontend). */
const callOnce = (page, path, options = {}) => page.evaluate(async ([p, o]) => {
    try { return { ok: true, body: await window.ub.api(p, o) }; } catch (e) { return { ok: false, status: e.status, message: e.message, errors: e.errors, body: e.body }; }
}, [path, options]);
/** The API rate limiter answers 429 under this test's call volume: wait and retry (reads and idempotent writes only). */
async function call(page, path, options = {}) {
    await budget(page, 1);
    for (let attempt = 0; ; attempt += 1) {
        const result = await callOnce(page, path, options);
        if (result.status !== 429 || attempt >= 6) return result;
        await page.waitForTimeout(5000);
    }
}
const key = () => `f2b-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;

async function seedFloor(page) {
    let areas = (await call(page, 'areas')).body.data;
    for (const area of AREAS) {
        if (!areas.some((a) => a.name === area.name)) {
            const created = await call(page, 'areas', { method: 'POST', body: area });
            if (!created.ok) throw new Error(`area ${area.name}: ${created.message}`);
        }
    }
    areas = (await call(page, 'areas')).body.data;
    let tables = (await call(page, 'tables')).body.data;
    for (const t of TABLES) {
        const areaId = areas.find((a) => a.name === t.area).id;
        const body = { code: t.code, area_id: areaId, capacity: t.capacity, active: t.active !== false };
        const found = tables.find((x) => x.code === t.code);
        const saved = found ? await call(page, `tables/${found.id}`, { method: 'PUT', body: { ...body, floor_position: found.floor_position || '' } })
            : await call(page, 'tables', { method: 'POST', body });
        if (!saved.ok) throw new Error(`table ${t.code}: ${saved.message}`);
    }
    // Every test table starts free: clear drafts, pay what is due (cash), close empty tabs.
    tables = (await call(page, 'tables')).body.data;
    for (const t of tables.filter((x) => x.session_id && TABLES.some((y) => y.code === x.code))) {
        const id = t.session_id;
        await call(page, `table-sessions/${id}/items`, { method: 'DELETE' });
        const tab = (await call(page, `table-sessions/${id}`)).body.data;
        const due = tab.sale ? Number(tab.sale.total_amount) - Number(tab.sale.amount_paid) : 0;
        const done = due > 0 && tab.sale.items.length
            ? await call(page, `table-sessions/${id}/settle`, { method: 'POST', body: { client_id: key(), payments: [{ method: 'cash', amount: String(due) }] } })
            : await call(page, `table-sessions/${id}/close`, { method: 'POST' });
        if (!done.ok) throw new Error(`reset tab ${t.code}: ${done.message}`);
    }
}

const stockOf = async (page, name) => (await call(page, 'pos/products', { query: { q: name } })).body.data.find((p) => p.name === name).stock;
const tabId = (page) => Number(new URL(page.url()).pathname.match(/tabs\/(\d+)/)[1]);
const tile = (page, name) => page.locator('[data-pos-tiles] .ub-product-tile', { hasText: name });
const floorTile = (page, code) => page.locator(`[data-ub-floor] [data-table="${code}"]`);
const drafts = (page) => page.locator('[data-tab-drafts] .ub-order-line');
const bill = (page) => page.locator('[data-tab-bill] .ub-bill__line');

async function openFloor(page) {
    await budget(page, 4);
    await page.goto(`${BASE}/tables`);
    await page.locator('[data-ub-floor] .ub-table-tile').first().waitFor();
}
async function openTab(page, code, waiter = null) {
    await openFloor(page);
    await budget(page, 8);
    await floorTile(page, code).click();
    await page.locator('#floor-open-tab').waitFor({ state: 'visible' });
    if (waiter) await page.locator('[data-floor-waiter]').selectOption({ label: waiter });
    await Promise.all([page.waitForURL(/\/tables\/tabs\/\d+/), page.locator('[data-floor-open-submit]').click()]);
    await waitTab(page);
}
async function waitTab(page) {
    await page.locator('[data-pos-tiles] .ub-product-tile').first().waitFor();
    await page.waitForFunction(() => document.querySelector('[data-tab-code]')?.textContent !== '…');
}
/** Wait until every queued tab write has finished (the Serve/Pay buttons leave the busy state). */
const settledUi = (page) => page.waitForFunction(() => !document.querySelector('[data-tab-pay]')?.hasAttribute('aria-busy'))
    .then(() => page.waitForTimeout(400));
async function addDraft(page, name, unitIndex = null) {
    await budget(page, 2);
    const before = await draftQty(page);
    await tile(page, name).click();
    if (unitIndex !== null) {
        await page.locator('#pos-units').waitFor({ state: 'visible' });
        await page.locator('#pos-units .ub-unit-choice').nth(unitIndex).click();
    }
    await page.waitForFunction((b) => Number(document.querySelector('[data-tab-draft-count]').textContent) > b, before);
}
const draftQty = async (page) => Number(await page.locator('[data-tab-draft-count]').textContent());
async function serve(page) {
    await budget(page, 4);
    // The server's answer, not a toast: an older toast may still be on screen.
    await Promise.all([page.waitForResponse((r) => r.url().endsWith('/serve')), page.locator('[data-tab-serve]').click()]);
    await settledUi(page);
}
async function pay(page) {
    await budget(page, 4);
    await page.locator('[data-tab-pay]').click();
    const done = page.locator('#tab-done');
    const alert = page.locator('[data-tab-panel] .ub-order__pay [data-ub-form-error]');
    await Promise.race([done.waitFor({ state: 'visible', timeout: 15000 }), alert.waitFor({ state: 'visible', timeout: 15000 })]).catch(() => {});
    if (await done.isVisible()) {
        const get = (k) => done.locator(`[data-tab-done="${k}"]`).textContent();
        return { ok: true, receipt: await get('receipt_no'), total: await get('total'), paid: await get('paid'), credit: await get('credit'),
            outstanding: await get('outstanding'), closed: await done.locator('[data-tab-done-floor]').isVisible() };
    }
    return { ok: false, message: await alert.textContent() };
}
async function closeDone(page) {
    const stay = page.locator('#tab-done [data-tab-done-stay]');
    if (await stay.isVisible()) await stay.click(); else await page.keyboard.press('Escape');
    await page.locator('#tab-done').waitFor({ state: 'hidden' });
}
const due = (page) => page.locator('[data-tab-due]').textContent();
const payAmount = (page, i = 0) => page.locator('[data-pos-pay-amount]').nth(i);

// ---------------------------------------------------------------- 0. Seed (owner)
const owner = await session('f1_owner');
await seedFloor(owner.page);
console.log('Seeded the floor through /api/v1.');

// ---------------------------------------------------------------- 1. Flows (cashier)
const cashier = await session('f1_cashier');
let mainTab = 0;
{
    const { page } = cashier;
    await openFloor(page);
    check('floor: both test areas are listed with chips', await page.locator('[data-floor-areas] [data-area]').count() >= 3);
    check('floor: T-01 is a free table', (await floorTile(page, 'T-01').textContent()).includes('Free'));
    check('floor: an inactive table is out of service and disabled', await floorTile(page, 'I-09').isDisabled()
        && (await floorTile(page, 'I-09').textContent()).includes('Out of service'));
    await page.locator('[data-floor-open-only]').check();
    check('floor: "Open tabs only" hides free tables', await floorTile(page, 'T-01').count() === 0);
    check('floor: the filter is kept in the URL', page.url().includes('open=1'));
    await page.locator('[data-floor-open-only]').uncheck();
    await page.locator('[data-floor-areas] [data-area]', { hasText: 'Inside (test)' }).click();
    check('floor: an area chip shows only its tables', await floorTile(page, 'T-01').count() === 0 && await floorTile(page, 'I-01').count() === 1);
    await page.locator('[data-floor-areas] [data-area]', { hasText: 'All areas' }).click();

    // Open a tab with a waiter.
    await openTab(page, 'T-01', 'Claudine Mukamana');
    mainTab = tabId(page);
    check('tab: header shows the table and the waiter', (await page.locator('[data-tab-code]').textContent()) === 'T-01'
        && (await page.locator('[data-tab-meta]').textContent()).includes('Claudine Mukamana'));
    check('cashier sees no manager actions', await page.locator('[data-tab-manage]').count() === 0 && await page.locator('#tab-void').count() === 0);
    check('an open tab with nothing served offers "Close empty tab"', await page.locator('[data-tab-close-open]').isVisible());

    // Draft round: nothing billed, no stock taken.
    const fantaBefore = await stockOf(page, 'Fanta Orange 30cl');
    await addDraft(page, 'Fanta Orange 30cl');
    await addDraft(page, 'Fanta Orange 30cl');
    check('draft: two taps make 2 Fanta in the round', await draftQty(page) === 2, await draftQty(page));
    check('draft: no stock taken before serving', (await stockOf(page, 'Fanta Orange 30cl')) === fantaBefore);
    check('draft: nothing on the bill yet', await bill(page).count() === 0);
    await drafts(page).first().locator('[data-tab-step="1"]').click();
    await page.waitForFunction(() => document.querySelector('[data-tab-draft-count]').textContent === '3');
    await drafts(page).first().locator('[data-tab-step="-1"]').click();
    await page.waitForFunction(() => document.querySelector('[data-tab-draft-count]').textContent === '2');
    check('draft: + and − change the quantity on the server', await draftQty(page) === 2);
    await addDraft(page, 'Mutzig 33cl');
    await drafts(page).filter({ hasText: 'Mutzig' }).locator('[data-tab-remove]').click();
    await page.waitForFunction(() => !document.querySelector('[data-tab-drafts]').textContent.includes('Mutzig'));
    check('draft: remove takes a line out of the round', await drafts(page).count() === 1);

    // Serve: billed once, stock taken once.
    await serve(page);
    check('serve: the bill shows 2 × 600 = 1,200', (await bill(page).first().textContent()).includes('2 × 600 RWF') && (await due(page)) === '1,200 RWF');
    check('serve: the round is empty again', await drafts(page).count() === 0);
    check('serve: stock goes down by 2', (await stockOf(page, 'Fanta Orange 30cl')) === fantaBefore - 2);

    // Partial payment: the tab stays open.
    await payAmount(page).fill('500');
    check('partial: the balance says the rest stays on the tab', (await page.locator('[data-pos-balance]').textContent()).includes('700 RWF stays open'));
    check('partial: the debtor section appears for the unpaid part', await page.locator('[data-pos-customer]').isVisible());
    const partial = await pay(page);
    check('partial: 500 recorded, 700 still due, tab open', partial.ok && partial.paid === '500 RWF' && partial.outstanding === '700 RWF' && !partial.closed, JSON.stringify(partial));
    await closeDone(page);
    check('partial: "Due now" is 700', (await due(page)) === '700 RWF');

    // Second round with a unit choice.
    await addDraft(page, 'Primus 72cl', 0);
    await serve(page);
    check('second round: due is 700 + 1,200 = 1,900', (await due(page)) === '1,900 RWF', await due(page));

    // Refusal: drafts pending when settling the whole bill.
    await addDraft(page, 'Fanta Orange 30cl');
    const pending = await pay(page);
    check('settle with an unserved round is refused with the server message', !pending.ok && /unserved draft/i.test(pending.message), JSON.stringify(pending));
    await page.locator('[data-tab-clear]').click();
    await page.waitForFunction(() => document.querySelector('[data-tab-draft-count]').textContent === '0');

    // Lost answer + retry = one payment; split settlement closes the tab.
    await payAmount(page).fill('900');
    await page.locator('[data-pos-add-payment]').click();
    await page.locator('[data-pos-pay-ref]').nth(1).fill('MM-TAB-001');
    let dropped = false;
    page.expectNetErrors = true;
    await page.route('**/api/v1/table-sessions/*/settle', async (route) => {
        if (!dropped) { dropped = true; await route.fetch(); await route.abort('failed'); return; }
        await route.continue();
    });
    await pay(page);
    // F7b: a lost answer keeps the payment on this device under the same key; it is sent when the server answers again.
    check('lost answer: the payment is kept on this device', await page.locator('#tab-kept').isVisible());
    await page.locator('#tab-kept [data-ub-close]').first().click();
    await page.waitForFunction(() => document.querySelector('[data-tab-status-text]')?.textContent === 'Closed' && document.querySelector('[data-ub-offline]').hidden, null, { timeout: 40000 }).catch(() => {});
    await page.unroute('**/api/v1/table-sessions/*/settle');
    page.expectNetErrors = false;
    const detail = (await call(page, `table-sessions/${mainTab}`)).body.data;
    check('lost answer + retry: the tab is closed', detail.status === 'closed', detail.status);
    const sales = (await call(page, 'sales', { query: { per_page: 5 } })).body.data;
    const tabSale = sales.find((s) => s.table_session_id === mainTab);
    const saleDetail = tabSale ? (await call(page, `sales/${tabSale.id}`)).body.data : null;
    check('lost answer + retry: payments are 500 + 900 + 1,000 (no duplicate)', saleDetail && saleDetail.payments.length === 3
        && saleDetail.payments.reduce((n, p) => n + Number(p.amount), 0) === 2400, JSON.stringify(saleDetail?.payments));
    check('closed tab: the page says closed and links back to the floor', await page.locator('[data-tab-closed]').isVisible());
    await openFloor(page);
    check('floor: T-01 is free again', (await floorTile(page, 'T-01').textContent()).includes('Free'));

    // Debtor: the rest goes on a customer's account and the tab closes (D-071).
    await openTab(page, 'T-02');
    await addDraft(page, 'Fanta Orange 30cl');
    await serve(page);
    await payAmount(page).fill('');
    await page.locator('[data-pos-customer-q]').fill('Mukamana');
    await page.locator('[data-pos-customer-results] button', { hasText: 'Mukamana' }).click();
    check('debtor: the pay button says "Put 600 RWF on credit"', (await page.locator('[data-tab-pay]').textContent()).includes('Put 600 RWF on credit'));
    const credit = await pay(page);
    check('debtor: 600 on credit, tab closed', credit.ok && credit.credit === '600 RWF' && credit.closed, JSON.stringify(credit));
    await page.keyboard.press('Escape');

    // Close an empty tab.
    await openTab(page, 'T-03');
    await page.locator('[data-tab-close-open]').click();
    await page.locator('#tab-close button[type="submit"]').click();
    await page.waitForFunction(() => document.querySelector('[data-tab-status-text]')?.textContent === 'Closed');
    check('empty tab: closed without a sale', await page.locator('[data-tab-closed]').isVisible());

    // Refusal: serving more than in stock (Mutzig has 6).
    await openTab(page, 'T-03');
    await addDraft(page, 'Mutzig 33cl');
    await drafts(page).first().locator('[data-tab-qty]').fill('7');
    await drafts(page).first().locator('[data-tab-qty]').press('Enter');
    await drafts(page).first().locator('[data-tab-qty]').blur();
    await page.waitForFunction(() => document.querySelector('[data-tab-draft-count]').textContent === '7');
    const mutzigBefore = await stockOf(page, 'Mutzig 33cl');
    await page.locator('[data-tab-serve]').click();
    await page.locator('.ub-toast--danger').first().waitFor({ timeout: 10000 }).catch(() => {});
    check('serve beyond stock is refused with a message', /stock|available/i.test(await page.locator('.ub-toast--danger').first().textContent().catch(() => '')));
    check('serve beyond stock: nothing billed, stock unchanged', await bill(page).count() === 0 && (await stockOf(page, 'Mutzig 33cl')) === mutzigBefore);
    await page.locator('[data-tab-clear]').click();
    await page.waitForFunction(() => document.querySelector('[data-tab-draft-count]').textContent === '0');
    await page.locator('[data-tab-close-open]').click();
    await page.locator('#tab-close button[type="submit"]').click();
    await page.waitForFunction(() => document.querySelector('[data-tab-status-text]')?.textContent === 'Closed');
    check('cashier pages had no console/CSP errors', page.errors.length === 0, page.errors.slice(0, 3).join(' | '));
}

// ---------------------------------------------------------------- 1b. Manager actions
const manager = await session('f1_manager');
let matrixTab = 0;
{
    const { page } = manager;
    await openTab(page, 'I-01');
    await addDraft(page, 'Fanta Orange 30cl');
    await addDraft(page, 'Fanta Orange 30cl');
    await serve(page);
    const before = await stockOf(page, 'Fanta Orange 30cl');
    await bill(page).first().locator('[data-tab-void]').click();
    await page.locator('#tab-void').waitFor({ state: 'visible' });
    await page.locator('#tab-void-reason').fill('no');
    await page.locator('#tab-void button[type="submit"]').click();
    await page.locator('#tab-void-reason[aria-invalid="true"], #tab-void [data-ub-form-error]:not([hidden])').first().waitFor({ timeout: 10000 }).catch(() => {});
    check('void: a short reason is refused', await page.locator('#tab-void').isVisible());
    // Void every served line (two taps may be one or two lines).
    for (let guard = 0; guard < 3 && await bill(page).count() > 0; guard += 1) {
        const lines = await bill(page).count();
        if (!(await page.locator('#tab-void').isVisible())) {
            await bill(page).first().locator('[data-tab-void]').click();
            await page.locator('#tab-void').waitFor({ state: 'visible' });
        }
        await page.locator('#tab-void-reason').fill('Spilled, replaced free');
        await page.locator('#tab-void button[type="submit"]').click();
        await page.locator('#tab-void').waitFor({ state: 'hidden' });
        await page.waitForFunction((n) => document.querySelectorAll('[data-tab-bill] .ub-bill__line').length < n, lines);
    }
    check('void: the lines leave the bill and their stock comes back', await bill(page).count() === 0 && (await stockOf(page, 'Fanta Orange 30cl')) === before + 2);
    check('void: a tab with every line voided may be closed', await page.locator('[data-tab-close-open]').isVisible());

    await addDraft(page, 'Fanta Orange 30cl');
    await serve(page);
    // Transfer I-01 → I-02.
    await page.locator('[data-ub-open="tab-transfer"]').click();
    await page.locator('#tab-transfer').waitFor({ state: 'visible' });
    await page.waitForFunction(() => [...document.querySelectorAll('[data-tab-free-tables] option')].some((o) => o.textContent.startsWith('I-02')));
    await page.locator('[data-tab-free-tables]').selectOption({ label: 'I-02 · Inside (test)' });
    await page.locator('#tab-transfer-reason').fill('Guests moved inside');
    await page.locator('#tab-transfer button[type="submit"]').click();
    await page.locator('#tab-transfer').waitFor({ state: 'hidden' });
    await page.waitForFunction(() => document.querySelector('[data-tab-code]').textContent === 'I-02');
    check('transfer: the tab now belongs to I-02', (await page.locator('[data-tab-code]').textContent()) === 'I-02');
    matrixTab = tabId(page);

    // Merge a T-01 tab into this one.
    const other = (await call(page, 'table-sessions', { method: 'POST', body: { table_id: (await call(page, 'tables')).body.data.find((t) => t.code === 'T-01').id, waiter_id: 0 } })).body.data;
    const fanta = (await call(page, 'pos/products', { query: { q: 'Fanta' } })).body.data[0];
    await call(page, `table-sessions/${other.id}/items`, { method: 'POST', body: { product_id: fanta.id, unit_id: fanta.units[0].id, quantity: 1 } });
    await call(page, `table-sessions/${other.id}/serve`, { method: 'POST' });
    await page.locator('[data-ub-open="tab-merge"]').click();
    await page.locator('#tab-merge').waitFor({ state: 'visible' });
    await page.waitForFunction(() => [...document.querySelectorAll('[data-tab-other-tabs] option')].some((o) => o.textContent.startsWith('T-01')));
    await page.locator('[data-tab-other-tabs]').selectOption({ index: 1 });
    await page.locator('#tab-merge-reason').fill('Same group of guests');
    await page.locator('#tab-merge button[type="submit"]').click();
    await page.locator('#tab-merge').waitFor({ state: 'hidden' });
    await page.waitForFunction(() => document.querySelector('[data-tab-due]').textContent === '1,200 RWF');
    check('merge: the bill holds both tabs (600 + 600)', (await due(page)) === '1,200 RWF', await due(page));

    // Manager discount on the settlement preview.
    await page.locator('#tab-discount').fill('200');
    check('discount: due now previews 1,000', (await due(page)) === '1,000 RWF', await due(page));
    check('manager pages had no console/CSP errors', page.errors.length === 0, page.errors.slice(0, 3).join(' | '));
    await page.locator('#tab-discount').fill('');
    await openFloor(page);
    check('floor: I-01 and T-01 are free, I-02 has the open tab', (await floorTile(page, 'I-01').textContent()).includes('Free')
        && (await floorTile(page, 'T-01').textContent()).includes('Free') && (await floorTile(page, 'I-02').textContent()).includes('1,200 RWF due'));
}
{
    const { context, page } = await session('f1_stock');
    const response = await page.goto(`${BASE}/tables`);
    check('stock manager gets the 403 page on /tables', response.status() === 403);
    await context.close();
}

// ---------------------------------------------------------------- 2. Matrix (manager, theme "system")
const matrix = [];
const state = await manager.context.storageState();
const PAGES = { floor: '/tables', tab: `/tables/tabs/${matrixTab}` };
for (const [name, path] of Object.entries(PAGES)) {
    for (const theme of THEMES) {
        for (const width of WIDTHS) {
            const { context, page } = await session(null, { viewport: { width, height: 900 }, colorScheme: theme, storageState: state }, 'f1_manager');
            await budget(page, 8);
            await page.goto(BASE + path, { waitUntil: 'networkidle' });
            if (name === 'tab') await waitTab(page);
            else await page.locator('[data-ub-floor] .ub-table-tile').first().waitFor();
            const actual = await page.evaluate(() => document.documentElement.dataset.theme);
            const overflow = await page.evaluate(() => {
                const w = document.documentElement.clientWidth;
                const offenders = [...document.querySelectorAll('body *')].filter((el) => {
                    const r = el.getBoundingClientRect();
                    if (r.width === 0 || r.right <= w + 1) return false;
                    return !el.closest('.ub-table-wrap, .ub-chips, .ub-tabs__list, .ub-visually-hidden, dialog:not([open]), .ub-sidebar, [hidden]');
                }).slice(0, 5).map((el) => `${el.tagName.toLowerCase()}.${[...el.classList].join('.')}`);
                return { scrollWidth: document.documentElement.scrollWidth, width: w, offenders };
            });
            const axe = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
            const serious = axe.violations.filter((v) => ['serious', 'critical'].includes(v.impact));
            const ok = actual === theme && overflow.scrollWidth <= overflow.width && !overflow.offenders.length && !serious.length && !page.errors.length;
            matrix.push({ name, theme, width, ok, actual, scroll: overflow.scrollWidth, offenders: overflow.offenders,
                axe: axe.violations.map((v) => `${v.impact}: ${v.id} (${v.nodes.length}) ${v.nodes[0]?.target?.[0] ?? ''}`), errors: page.errors });
            if (SHOTS && SHOT_WIDTHS.has(width)) await page.screenshot({ path: `${SHOTS}/${name}-${width}-${theme}.jpg`, type: 'jpeg', quality: 70, fullPage: name !== 'tab' });
            await context.close();
        }
    }
}

// ---------------------------------------------------------------- 3. Keyboard (cashier)
{
    const { page } = cashier;
    const focused = () => page.evaluate(() => {
        const el = document.activeElement;
        const style = getComputedStyle(el);
        return { tag: el.tagName.toLowerCase(), id: el.id, data: Object.keys(el.dataset).join(','), table: el.dataset.table || '',
            ring: style.outlineStyle !== 'none' || style.boxShadow !== 'none' };
    });
    await openFloor(page);
    await page.locator('[data-floor-open-only]').focus();
    for (let guard = 0; guard < 20 && (await focused()).table !== 'T-03'; guard += 1) await page.keyboard.press('Tab');
    const onTile = await focused();
    check('kbd: a free table is focusable and shows focus', onTile.table === 'T-03' && onTile.ring, JSON.stringify(onTile));
    await page.keyboard.press('Enter');
    await page.locator('#floor-open-tab').waitFor({ state: 'visible' });
    check('kbd: Enter opens the dialog with focus inside', await page.evaluate(() => !!document.activeElement.closest('#floor-open-tab')));
    await page.keyboard.press('Escape');
    check('kbd: Escape closes the dialog', !(await page.locator('#floor-open-tab').isVisible()));
    await floorTile(page, 'T-03').focus();
    await page.keyboard.press('Enter');
    await page.locator('#floor-open-tab').waitFor({ state: 'visible' });
    await page.locator('[data-floor-open-submit]').focus();
    await Promise.all([page.waitForURL(/\/tables\/tabs\/\d+/), page.keyboard.press('Enter')]);
    await waitTab(page);
    check('kbd: Enter on "Open tab" opens the tab page', /\/tables\/tabs\/\d+/.test(page.url()));
    await tile(page, 'Fanta Orange 30cl').focus();
    await page.keyboard.press('Enter');
    await page.waitForFunction(() => document.querySelector('[data-tab-draft-count]').textContent === '1');
    check('kbd: Enter on a product adds it to the round', await draftQty(page) === 1);
    await page.locator('[data-tab-serve]').focus();
    await page.keyboard.press('Enter');
    await page.waitForFunction(() => document.querySelectorAll('[data-tab-bill] .ub-bill__line').length === 1);
    check('kbd: Enter on Serve bills the round', await bill(page).count() === 1);
    if (SHOTS) await page.screenshot({ path: `${SHOTS}/keyboard-tab.jpg`, type: 'jpeg', quality: 70 });
}

await browser.close();

for (const c of checks) console.log(`${c.ok ? 'PASS' : 'FAIL'} ${c.name}${c.detail && !c.ok ? ` -- ${c.detail.slice(0, 300)}` : ''}`);
for (const r of matrix) {
    console.log(`${r.ok ? 'PASS' : 'FAIL'} ${r.name.padEnd(6)} ${r.theme.padEnd(5)} ${String(r.width).padStart(4)}px scroll=${r.scroll} axe=[${r.axe.join('; ')}]`
        + (r.actual !== r.theme ? ` theme=${r.actual}` : '') + (r.offenders.length ? ` overflow=${r.offenders.join(',')}` : '')
        + (r.errors.length ? ` errors=${r.errors.length}: ${r.errors[0].slice(0, 160)}` : ''));
}
if (SHOTS) writeFileSync(`${SHOTS}/results.json`, JSON.stringify({ checks, matrix }, null, 2));
const passed = checks.filter((c) => c.ok).length;
const mPassed = matrix.filter((r) => r.ok).length;
console.log(`flows+keyboard: ${passed}/${checks.length} passed; matrix: ${mPassed}/${matrix.length} passed`);
process.exit(passed === checks.length && mPassed === matrix.length ? 0 : 1);
