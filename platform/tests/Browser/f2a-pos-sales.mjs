// F2a browser checks (D-068) against a server on the THROWAWAY database umucyo_f1_browser_test
// (accounts from f1-seed.php). Never point it at umucyo_dev or real data.
//
//   node tests/Browser/f2a-pos-sales.mjs http://localhost:8001 [screenshot-dir] [--seed-only]
//
// 0. Seed through the real /api/v1 as the test owner (same validation, ledgers and audit as production):
//    categories, products with units, stock corrected to fixed targets, customers, an open cash session.
//    Re-running corrects stock back to the targets (append-only stock movements; nothing is deleted).
// 1. Flows: catalogue, search and barcode, unit picker, cash sale, a lost answer = one sale,
//    split payment, credit sale, refusals (credit limit, stock, discount role), no cash session → open,
//    offline notice (the offline flows are in f7a-offline.mjs), sales list and filters, manager cancel (stock back), receipt always light.
// 2. Matrix: axe + overflow + console/CSP errors on /pos, /sales, a sale, its receipt (8 widths × 2 themes).
// 3. Keyboard: search Enter adds, tiles and steppers by keyboard, unit picker Esc, charge and dialog focus.
import { chromium } from '@playwright/test';
import { AxeBuilder } from '@axe-core/playwright';
import { mkdirSync, writeFileSync } from 'node:fs';

const BASE = process.argv[2] || 'http://localhost:8001';
const SHOTS = process.argv[3] && !process.argv[3].startsWith('--') ? process.argv[3] : null;
const SEED_ONLY = process.argv.includes('--seed-only');
const PASSWORD = 'Browser-Test-1'; // local test value from f1-seed.php
const WIDTHS = [320, 375, 390, 768, 1024, 1280, 1440, 1920];
const THEMES = ['light', 'dark'];
const SHOT_WIDTHS = new Set([375, 768, 1440]);

const CATALOGUE = [
    { name: 'Primus 72cl', category: 'Beers (test)', base: 'bottle', buy: '800', sell: '1200', min: 5, barcode: '6001234567890', units: [{ name: 'crate', factor: '12', price: '13000' }], stock: 60 },
    { name: 'Fanta Orange 30cl', category: 'Soft drinks (test)', base: 'bottle', buy: '400', sell: '600', min: 5, stock: 40 },
    { name: 'Mutzig 33cl', category: 'Beers (test)', base: 'bottle', buy: '900', sell: '1500', min: 10, stock: 6 },
    { name: 'Skol Gatanu', category: 'Beers (test)', base: 'can', buy: '700', sell: '1000', min: 5, stock: 0 },
];
const CUSTOMERS = [{ full_name: 'Mukamana Alice (test)', credit_limit: '20000' }, { full_name: 'Habimana Eric (test)', credit_limit: '0' }];

const browser = await chromium.launch();
const checks = [];
const check = (name, ok, detail = '') => { checks.push({ name, ok: !!ok, detail: String(detail ?? '') }); };
if (SHOTS) mkdirSync(SHOTS, { recursive: true });

async function session(username, options = {}) {
    const context = await browser.newContext({ viewport: { width: 1280, height: 900 }, ...options });
    const page = await context.newPage();
    page.errors = [];
    page.on('console', (m) => {
        if (m.type() !== 'error' || /status of (401|403|404|409|419|422)/.test(m.text())) return;
        if (page.expectNetErrors && /net::ERR_(FAILED|INTERNET_DISCONNECTED)/.test(m.text())) return; // deliberate abort / offline steps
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
const call = (page, path, options = {}) => page.evaluate(async ([p, o]) => {
    try { return { ok: true, body: await window.ub.api(p, o) }; } catch (e) { return { ok: false, status: e.status, message: e.message, errors: e.errors, body: e.body }; }
}, [path, options]);

async function seed(page) {
    const categories = (await call(page, 'categories', { query: { per_page: 100 } })).body.data;
    const categoryId = async (name) => {
        const found = categories.find((c) => c.name === name);
        if (found) return found.id;
        const created = await call(page, 'categories', { method: 'POST', body: { name, description: '' } });
        if (!created.ok) throw new Error(`category: ${created.message}`);
        categories.push(created.body.data);
        return created.body.data.id;
    };
    for (const item of CATALOGUE) {
        let product = (await call(page, 'pos/products', { query: { q: item.name, per_page: 5 } })).body.data.find((p) => p.name === item.name);
        if (!product) {
            const created = await call(page, 'products', { method: 'POST', body: {
                name: item.name, category_id: await categoryId(item.category), brand: '', barcode: item.barcode || '', base_unit: item.base,
                purchase_price: item.buy, selling_price: item.sell, min_stock: String(item.min), status: 'active', units: item.units || [],
            } });
            if (!created.ok) throw new Error(`product ${item.name}: ${created.message}`);
            product = (await call(page, 'pos/products', { query: { q: item.name, per_page: 5 } })).body.data.find((p) => p.name === item.name);
        }
        const base = product.units.find((u) => u.is_base) || product.units[0];
        const diff = item.stock - product.stock;
        if (diff !== 0) {
            const adjusted = await call(page, 'stock/adjustments', { method: 'POST', body: {
                product_id: product.id, unit_id: base.id, quantity: String(Math.abs(diff)), type: 'correction',
                direction: diff > 0 ? 'increase' : 'decrease', reason: 'F2a browser test: reset to the test stock level',
            } });
            if (!adjusted.ok) throw new Error(`stock ${item.name}: ${adjusted.message}`);
        }
    }
    const customers = (await call(page, 'customers', { query: { per_page: 100 } })).body.data;
    for (const c of CUSTOMERS) {
        if (!customers.some((x) => x.full_name === c.full_name)) {
            const created = await call(page, 'customers', { method: 'POST', body: { ...c, phone: '', address: '', status: 'active' } });
            if (!created.ok) throw new Error(`customer: ${created.message}`);
        }
    }
    await ensureSession(page, true);
    // Every run sells 1,000 RWF on credit to Alice: pay her debts, or the 20,000 limit is reached after some runs.
    const alice = (await call(page, 'customers', { query: { per_page: 100 } })).body.data.find((c) => c.full_name === CUSTOMERS[0].full_name);
    const debts = (await call(page, `customers/${alice.id}/debts`, { query: { per_page: 100 } })).body.data;
    const owed = debts.reduce((sum, d) => sum + Number(d.balance), 0);
    if (owed > 0) {
        const paid = await call(page, `customers/${alice.id}/payments`, { method: 'POST', body: { amount: String(owed), payment_method: 'cash', reference: '', notes: 'F2a browser test: reset' } });
        if (!paid.ok) throw new Error(`debt payment: ${paid.message}`);
    }
}

async function ensureSession(page, open) {
    const current = await call(page, 'cash/sessions/current');
    if (open && !current.body.data) {
        const opened = await call(page, 'cash/sessions', { method: 'POST', body: { opening_balance: '20000' } });
        if (!opened.ok) throw new Error(`open session: ${opened.message}`);
    }
    if (!open && current.body.data) {
        const closed = await call(page, `cash/sessions/${current.body.data.id}/close`, { method: 'POST', body: { counted: String(current.body.summary.expected), notes: 'F2a browser test' } });
        if (!closed.ok) throw new Error(`close session: ${closed.message}`);
    }
}

const owner = await session('f1_owner');
await seed(owner.page);
console.log('Seeded the throwaway database through /api/v1.');
if (SEED_ONLY) { await browser.close(); process.exit(0); }

// ---------------------------------------------------------------- helpers for the POS
const stockOf = async (page, name) => (await call(page, 'pos/products', { query: { q: name, per_page: 5 } })).body.data.find((p) => p.name === name).stock;
const salesTotal = async (page) => (await call(page, 'sales', { query: { per_page: 1 } })).body.meta.total;
const tile = (page, name) => page.locator('[data-pos-tiles] .ub-product-tile', { hasText: name });
async function openPos(page) {
    await page.goto(`${BASE}/pos`);
    await page.locator('[data-pos-tiles] .ub-product-tile').first().waitFor();
    await page.locator('[data-pos-session-text]').filter({ hasNotText: 'Checking' }).waitFor();
}
async function charge(page) {
    await page.locator('[data-pos-charge]').click();
    const done = page.locator('#pos-done');
    const alert = page.locator('[data-pos-order] [data-ub-form-error]');
    await Promise.race([done.waitFor({ state: 'visible', timeout: 15000 }), alert.waitFor({ state: 'visible', timeout: 15000 })]).catch(() => {});
    if (await done.isVisible()) {
        const receipt = await done.locator('[data-pos-done="receipt_no"]').textContent();
        return { ok: true, receipt, total: await done.locator('[data-pos-done="total_amount"]').textContent(), credit: await done.locator('[data-pos-done="credit_amount"]').textContent() };
    }
    return { ok: false, message: await alert.textContent() };
}
async function newSale(page) {
    await page.locator('#pos-done [data-pos-new-sale]').click();
    await page.locator('#pos-done').waitFor({ state: 'hidden' });
}

// ---------------------------------------------------------------- 1. Flows (cashier)
const cashier = await session('f1_cashier');
{
    const { page } = cashier;
    await openPos(page);
    check('catalogue: 4 test products as tiles', await page.locator('[data-pos-tiles] .ub-product-tile').count() >= 4);
    check('out of stock tile is disabled', await tile(page, 'Skol Gatanu').isDisabled());
    check('low stock shows a "left" badge', (await tile(page, 'Mutzig 33cl').textContent()).includes('6 left'));
    check('cashier sees no discount field', await page.locator('#pos-discount').count() === 0);
    check('cash session badge says open', (await page.locator('[data-pos-session-text]').textContent()).includes('open'));

    await page.locator('[data-pos-search]').fill('fanta');
    check('search filters tiles', await page.locator('[data-pos-tiles] .ub-product-tile').count() === 1);
    await page.locator('[data-pos-search]').fill('');

    // Barcode + Enter on a product with two units opens the unit picker.
    await page.locator('[data-pos-search]').fill('6001234567890');
    await page.locator('[data-pos-search]').press('Enter');
    await page.locator('#pos-units').waitFor({ state: 'visible' });
    check('barcode Enter opens the unit picker (bottle / crate)', await page.locator('#pos-units .ub-unit-choice').count() === 2);
    await page.locator('#pos-units .ub-unit-choice').first().click();
    check('unit picker adds the line', (await page.locator('[data-pos-lines] .ub-order-line').count()) === 1);

    // Cash sale: Primus ×1 + Fanta ×2 = 1,200 + 1,200.
    await tile(page, 'Fanta Orange 30cl').click();
    await page.locator('[data-pos-lines] .ub-order-line', { hasText: 'Fanta' }).locator('[data-pos-step="1"]').click();
    check('preview total 2,400 RWF', (await page.locator('[data-pos-total]').textContent()) === '2,400 RWF');
    check('first payment follows the total', await page.locator('[data-pos-pay-amount]').first().inputValue() === '2400');
    const before = await salesTotal(page);
    const stockBefore = await stockOf(page, 'Fanta Orange 30cl');
    const sale1 = await charge(page);
    check('cash sale saved with the server total', sale1.ok && sale1.total === '2,400 RWF', JSON.stringify(sale1));
    check('one sale row and stock down by 2', (await salesTotal(page)) === before + 1 && (await stockOf(page, 'Fanta Orange 30cl')) === stockBefore - 2);
    check('receipt link points at the sale receipt', /\/sales\/\d+\/receipt\?print=1$/.test(await page.locator('[data-pos-done-print]').getAttribute('href')));
    await newSale(page);
    check('new sale: order is empty', await page.locator('[data-pos-lines] .ub-order-line').count() === 0);

    // Lost answer: the server saved the sale, the page never heard; it waits on the device and is sent again = one sale.
    await tile(page, 'Fanta Orange 30cl').click();
    let dropped = false;
    page.expectNetErrors = true;
    await page.route('**/api/v1/sales', async (route) => {
        if (!dropped && route.request().method() === 'POST') { dropped = true; await route.fetch(); await route.abort('failed'); return; }
        await route.continue();
    });
    const beforeRetry = await salesTotal(page);
    await page.locator('[data-pos-charge]').click();
    await page.locator('#pos-kept').waitFor({ state: 'visible' }); // F7a: the sale waits on the device under the same key
    check('lost answer: the sale is saved on this device and the order is cleared', await page.locator('[data-pos-lines] .ub-order-line').count() === 0);
    await page.locator('#pos-kept').getByRole('button', { name: 'New sale' }).click();
    await page.waitForFunction(() => document.querySelector('[data-ub-offline]').hidden, null, { timeout: 45000 });
    check('lost answer, sent again by itself = exactly one sale', (await salesTotal(page)) === beforeRetry + 1);
    await page.unroute('**/api/v1/sales');
    page.expectNetErrors = false;

    // Double click on Charge: one sale.
    await tile(page, 'Fanta Orange 30cl').click();
    const beforeDouble = await salesTotal(page);
    await page.locator('[data-pos-charge]').dblclick();
    await page.locator('#pos-done').waitFor({ state: 'visible' });
    check('double click on Charge = one sale', (await salesTotal(page)) === beforeDouble + 1);
    await newSale(page);

    // Split payment: cash + Mobile Money with a reference.
    await tile(page, 'Primus 72cl').click();
    await page.locator('#pos-units .ub-unit-choice').first().click();
    await page.locator('[data-pos-pay-amount]').first().fill('500');
    await page.locator('[data-pos-add-payment]').click();
    check('split payment row prefilled with the rest', await page.locator('[data-pos-pay-amount]').nth(1).inputValue() === '700');
    check('reference field for Mobile Money', await page.locator('[data-pos-pay-ref]').nth(1).isVisible());
    await page.locator('[data-pos-pay-ref]').nth(1).fill('MM-TEST-001');
    const split = await charge(page);
    check('split payment saved', split.ok && split.total === '1,200 RWF', JSON.stringify(split));
    await newSale(page);

    // Credit sale within the limit: 1,500 with 500 paid → 1,000 on Alice's account.
    await tile(page, 'Mutzig 33cl').click();
    check('paid in full: no customer is asked for', await page.locator('[data-pos-customer]').isHidden());
    await page.locator('[data-pos-pay-amount]').first().fill('500');
    check('an unpaid amount asks for the customer who owes it', await page.locator('[data-pos-customer]').isVisible());
    await page.locator('[data-pos-customer-q]').fill('Mukamana');
    await page.locator('[data-pos-customer-results] button', { hasText: 'Mukamana' }).click();
    check('balance says the rest goes on credit', (await page.locator('[data-pos-balance]').textContent()).includes('1,000 RWF goes on'));
    const credit = await charge(page);
    check('credit sale saved with 1,000 RWF on credit', credit.ok && credit.credit === '1,000 RWF', JSON.stringify(credit));
    await newSale(page);

    // Refusals with the server's message, nothing saved.
    const beforeRefusals = await salesTotal(page);
    await tile(page, 'Fanta Orange 30cl').click();
    await page.locator('[data-pos-pay-amount]').first().fill('');
    const noCustomer = await charge(page);
    check('unpaid amount without a customer is refused', !noCustomer.ok && /select a customer/i.test(noCustomer.message), JSON.stringify(noCustomer));
    await page.locator('[data-pos-customer-q]').fill('Habimana');
    await page.locator('[data-pos-customer-results] button', { hasText: 'Habimana' }).click();
    const noCredit = await charge(page);
    check('credit refused for a customer with limit 0', !noCredit.ok && /not authorized for credit/i.test(noCredit.message), JSON.stringify(noCredit));
    await page.locator('[data-pos-clear]').click();
    check('clear also forgets the customer', await page.locator('[data-pos-customer]').isHidden() && await page.locator('[data-pos-customer-picked]').isHidden());

    await tile(page, 'Mutzig 33cl').click();
    const qty = page.locator('[data-pos-lines] [data-pos-qty]').first();
    await qty.fill('7');
    await qty.press('Tab');
    const short = await charge(page);
    check('more than in stock refused by the server', !short.ok && /Not enough stock/i.test(short.message), JSON.stringify(short));
    check('stock error shown on the line', (await page.locator('[data-pos-lines] .ub-field__error, [data-pos-lines] [aria-invalid="true"]').count()) > 0);
    check('refusals saved nothing', (await salesTotal(page)) === beforeRefusals);
    await page.locator('[data-pos-clear]').click();

    // Offline: the button says the sale is saved on this device, the order is kept (F7a).
    await tile(page, 'Fanta Orange 30cl').click();
    page.expectNetErrors = true;
    await cashier.context.setOffline(true);
    await page.locator('[data-pos-offline]').waitFor({ state: 'visible' });
    check('offline: message shown and the button saves on this device', (await page.locator('[data-pos-charge]').textContent()).includes('Save on this device'));
    await cashier.context.setOffline(false);
    await page.locator('[data-pos-offline]').waitFor({ state: 'hidden' });
    page.expectNetErrors = false;
    check('online again: order kept and Charge enabled', await page.locator('[data-pos-lines] .ub-order-line').count() === 1 && !(await page.locator('[data-pos-charge]').isDisabled()));
    await page.locator('[data-pos-clear]').click();
    check('pos pages had no console/CSP errors', page.errors.length === 0, page.errors.slice(0, 3).join(' | '));
}

// No cash session: the POS explains it and opens one.
{
    await ensureSession(owner.page, false);
    const { page } = cashier;
    await openPos(page);
    check('no session: banner shown and Charge disabled', await page.locator('[data-pos-no-session]').isVisible());
    await tile(page, 'Fanta Orange 30cl').click();
    check('no session: Charge stays disabled with items', await page.locator('[data-pos-charge]').isDisabled());
    await page.locator('[data-pos-no-session] button').click();
    await page.locator('#pos-opening').fill('15000');
    await page.locator('#pos-open-session-form button[type="submit"]').click();
    await page.locator('[data-pos-no-session]').waitFor({ state: 'hidden' });
    check('session opened from the POS; order kept', await page.locator('[data-pos-lines] .ub-order-line').count() === 1);
    const sold = await charge(page);
    check('sale after opening the session', sold.ok, JSON.stringify(sold));
    await newSale(page);
}

// Manager: discount, sales list, cancel restores stock, receipt is light.
let saleId = null;
const manager = await session('f1_manager');
{
    const { page } = manager;
    await openPos(page);
    check('manager sees the discount field', await page.locator('#pos-discount').isVisible());
    await tile(page, 'Fanta Orange 30cl').click();
    await page.locator('[data-pos-lines] [data-pos-step="1"]').click();
    await page.locator('#pos-discount').fill('200');
    check('discount lowers the preview', (await page.locator('[data-pos-total]').textContent()) === '1,000 RWF');
    const stockBefore = await stockOf(page, 'Fanta Orange 30cl');
    const sale = await charge(page);
    check('discounted sale saved at 1,000 RWF', sale.ok && sale.total === '1,000 RWF', JSON.stringify(sale));
    saleId = Number((await page.locator('[data-pos-done-print]').getAttribute('href')).match(/sales\/(\d+)/)[1]);
    await newSale(page);

    await page.goto(`${BASE}/sales`);
    await page.waitForFunction(() => document.querySelector('[data-sales-table] tbody')?.textContent.includes('REC-'));
    const firstRow = await page.locator('[data-sales-table] tbody tr').first().textContent();
    check('sales list shows the newest sale first', firstRow.includes(sale.receipt), `${sale.receipt} vs ${firstRow}`);
    await page.locator('#sales-q').fill(sale.receipt); // live search: no Apply button (F4a)
    await page.waitForFunction((r) => document.querySelectorAll('[data-sales-table] tbody tr').length === 1 && document.querySelector('[data-sales-table] tbody').textContent.includes(r), sale.receipt);
    check('receipt search keeps the filter in the URL', page.url().includes(`q=${encodeURIComponent(sale.receipt)}`));

    await page.locator('[data-sales-table] tbody a').first().click();
    await page.waitForURL(`${BASE}/sales/${saleId}`);
    await page.locator('[data-sale-body]').waitFor({ state: 'visible' });
    check('sale detail shows lines and payments', await page.locator('[data-sale-lines] tbody tr').count() === 1 && (await page.locator('[data-field="total"]').textContent()) === '1,000 RWF');
    await page.getByRole('button', { name: 'Cancel sale' }).click();
    await page.locator('#sale-cancel-reason').fill('x');
    await page.locator('#sale-cancel button[type="submit"]').click();
    await page.locator('#sale-cancel .ub-field__error').waitFor();
    check('cancel needs a reason of 3+ characters (server message)', (await page.locator('#sale-cancel .ub-field__error').textContent()).includes('3 to 255'));
    await page.locator('#sale-cancel-reason').fill('Customer changed their mind');
    await Promise.all([page.waitForEvent('load'), page.locator('#sale-cancel button[type="submit"]').click()]);
    await page.locator('[data-sale-cancelled]').waitFor({ state: 'visible' });
    check('cancelled sale shows its reason and no cancel button', (await page.locator('[data-sale-cancelled]').textContent()).includes('changed their mind') && await page.getByRole('button', { name: 'Cancel sale' }).count() === 0);
    check('cancel returned the stock', (await stockOf(page, 'Fanta Orange 30cl')) === stockBefore);

    await call(page, 'auth/preferences', { method: 'PUT', body: { theme: 'dark' } });
    await page.goto(`${BASE}/sales/${saleId}/receipt`);
    await page.locator('[data-receipt-body]').waitFor({ state: 'visible' });
    check('receipt stays light with a dark preference', await page.evaluate(() => document.documentElement.dataset.theme) === 'light');
    check('receipt marks the sale cancelled', await page.locator('[data-receipt-cancelled]').isVisible());
    await call(page, 'auth/preferences', { method: 'PUT', body: { theme: 'system' } });
    check('manager pages had no console/CSP errors', page.errors.length === 0, page.errors.slice(0, 3).join(' | '));
}

// Stock manager: no POS.
{
    const { context, page } = await session('f1_stock');
    const response = await page.goto(`${BASE}/pos`);
    check('stock manager gets the 403 page on /pos', response.status() === 403);
    await context.close();
}

// ---------------------------------------------------------------- 2. Matrix (manager, theme "system")
const matrix = [];
const state = await manager.context.storageState();
const PAGES = { pos: '/pos', sales: '/sales', sale: `/sales/${saleId}`, receipt: `/sales/${saleId}/receipt` };
for (const [name, path] of Object.entries(PAGES)) {
    for (const theme of THEMES) {
        for (const width of WIDTHS) {
            const { context, page } = await session(null, { viewport: { width, height: 900 }, colorScheme: theme, storageState: state });
            await page.goto(BASE + path, { waitUntil: 'networkidle' });
            if (name === 'pos') {
                await page.locator('[data-pos-tiles] .ub-product-tile').first().waitFor();
                await tile(page, 'Fanta Orange 30cl').click(); // an order line and payment row in the layout
            }
            const expected = name === 'receipt' ? 'light' : theme;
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
            const ok = actual === expected && overflow.scrollWidth <= overflow.width && !overflow.offenders.length && !serious.length && !page.errors.length;
            matrix.push({ name, theme, width, ok, actual, scroll: overflow.scrollWidth, offenders: overflow.offenders,
                axe: axe.violations.map((v) => `${v.impact}: ${v.id} (${v.nodes.length}) ${v.nodes[0]?.target?.[0] ?? ''}`), errors: page.errors });
            if (SHOTS && SHOT_WIDTHS.has(width)) await page.screenshot({ path: `${SHOTS}/${name}-${width}-${theme}.jpg`, type: 'jpeg', quality: 70, fullPage: name !== 'pos' });
            await context.close();
        }
    }
}

// ---------------------------------------------------------------- 3. Keyboard (cashier)
{
    const { page } = cashier;
    await openPos(page);
    const focused = () => page.evaluate(() => {
        const el = document.activeElement;
        const style = getComputedStyle(el);
        return { tag: el.tagName.toLowerCase(), id: el.id, text: (el.textContent || '').trim().slice(0, 60), data: Object.keys(el.dataset).join(','),
            ring: style.outlineStyle !== 'none' || style.boxShadow !== 'none' };
    });
    await page.locator('[data-pos-search]').focus();
    await page.keyboard.type('fanta');
    await page.keyboard.press('Enter');
    check('kbd: Enter in search adds the single match', await page.locator('[data-pos-lines] .ub-order-line').count() === 1);
    await page.locator('[data-pos-search]').focus();
    await page.keyboard.type('fanta'); // one tile with one unit, whatever other scripts left in the catalogue
    await page.keyboard.press('Tab'); // clear button (visible only with text) or first chip
    let guard = 0;
    while (!(await focused()).data.includes('product') && guard < 15) { await page.keyboard.press('Tab'); guard += 1; }
    const onTile = await focused();
    check('kbd: tiles are reachable with Tab and show focus', onTile.data.includes('product') && onTile.ring, JSON.stringify(onTile));
    await page.keyboard.press('Enter');
    check('kbd: Enter on a tile adds it', await page.locator('[data-pos-lines] .ub-order-line').count() >= 1);

    const qtyBefore = Number(await page.locator('[data-pos-lines] [data-pos-qty]').first().inputValue());
    await page.locator('[data-pos-lines] [data-pos-step="1"]').first().focus();
    await page.keyboard.press('Space');
    check('kbd: Space on + raises the quantity and keeps focus', Number(await page.locator('[data-pos-lines] [data-pos-qty]').first().inputValue()) === qtyBefore + 1
        && (await focused()).data.includes('posStep'));

    await page.locator('[data-pos-search]').fill(''); // all tiles again
    await tile(page, 'Primus 72cl').focus();
    await page.keyboard.press('Enter');
    await page.locator('#pos-units').waitFor({ state: 'visible' });
    check('kbd: unit picker takes focus', await page.evaluate(() => !!document.activeElement.closest('#pos-units')));
    await page.keyboard.press('Escape');
    check('kbd: Escape closes the picker', !(await page.locator('#pos-units').isVisible()));

    await page.locator('[data-pos-pay-amount]').first().focus();
    guard = 0;
    while (!(await focused()).data.includes('posCharge') && guard < 10) { await page.keyboard.press('Tab'); guard += 1; }
    check('kbd: Tab from the payment reaches Charge', (await focused()).data.includes('posCharge'));
    await page.keyboard.press('Enter');
    await page.locator('#pos-done').waitFor({ state: 'visible' });
    check('kbd: Enter on Charge saves; the dialog has focus', await page.evaluate(() => !!document.activeElement.closest('#pos-done')));
    await page.keyboard.press('Escape');
    // The dialog's close event is queued, so wait briefly for the focus move.
    await page.waitForFunction(() => document.activeElement?.id === 'pos-q', null, { timeout: 2000 }).catch(() => {});
    check('kbd: closing the dialog returns to search', (await focused()).id === 'pos-q');
    if (SHOTS) await page.screenshot({ path: `${SHOTS}/keyboard-pos.jpg`, type: 'jpeg', quality: 70 });
}

await ensureSession(owner.page, true); // leave the throwaway database with an open session for manual testing
await browser.close();

for (const c of checks) console.log(`${c.ok ? 'PASS' : 'FAIL'} ${c.name}${c.detail && !c.ok ? ` -- ${c.detail.slice(0, 300)}` : ''}`);
for (const r of matrix) {
    console.log(`${r.ok ? 'PASS' : 'FAIL'} ${r.name.padEnd(8)} ${r.theme.padEnd(5)} ${String(r.width).padStart(4)}px scroll=${r.scroll} axe=[${r.axe.join('; ')}]`
        + (r.actual !== (r.name === 'receipt' ? 'light' : r.theme) ? ` theme=${r.actual}` : '') + (r.offenders.length ? ` overflow=${r.offenders.join(',')}` : '')
        + (r.errors.length ? ` errors=${r.errors.length}: ${r.errors[0].slice(0, 160)}` : ''));
}
if (SHOTS) writeFileSync(`${SHOTS}/results.json`, JSON.stringify({ checks, matrix }, null, 2));
const passed = checks.filter((c) => c.ok).length;
const mPassed = matrix.filter((r) => r.ok).length;
console.log(`flows+keyboard: ${passed}/${checks.length} passed; matrix: ${mPassed}/${matrix.length} passed`);
process.exit(passed === checks.length && mPassed === matrix.length ? 0 : 1);
