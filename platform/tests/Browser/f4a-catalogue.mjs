// F4a browser checks (D-078/D-079) against a server on the THROWAWAY database umucyo_f1_browser_test
// (accounts from f1-seed.php). Never point it at umucyo_dev or real data.
//
//   node tests/Browser/f4a-catalogue.mjs http://localhost:8001 [screenshot-dir]
//
// 0. Seed: the F2a seed (categories, products with a crate unit, stock, customers) by running
//    f2a-pos-sales.mjs --seed-only.
// 1. Flows (every save checked through the API): products list, search, low stock and category
//    filters in the URL; new product with a crate (price = base × units); refused input shown on
//    its fields with nothing saved; edit, add and remove a selling unit; a duplicate unit refused;
//    deactivate and activate; a manager's conversion change recorded in the history; the stock
//    manager has no conversion part; categories add, edit, deactivate, activate; suppliers add,
//    refused phone, edit, deactivate, activate, list and filter; a cashier gets 403.
//    Records made here are left inactive, so the point of sale stays as the F2 tests expect.
// 2. Matrix: axe + overflow + console/CSP errors on the six pages (8 widths × 2 themes).
// 3. Keyboard: the product form and the category dialog without a mouse.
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
const SHOT_WIDTHS = new Set([390, 768, 1024, 1440]);
const RUN = Date.now().toString(36).slice(-5);

execFileSync(process.execPath, [fileURLToPath(new URL('./f2a-pos-sales.mjs', import.meta.url)), BASE, '--seed-only'], { stdio: 'inherit' });

const browser = await chromium.launch();
const checks = [];
const check = (name, ok, detail = '') => { checks.push({ name, ok: !!ok, detail: String(detail ?? '') }); if (!ok) console.log(`FAIL now: ${name} ${detail ?? ''}`); };
if (SHOTS) mkdirSync(SHOTS, { recursive: true });

// The API allows 60 requests a minute per user (F2b-1); this script paces itself under 55.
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
        if (m.type() !== 'error' || /status of (401|403|404|409|419|422|429)/.test(m.text())) return;
        page.errors.push(m.text());
    });
    page.on('pageerror', (e) => page.errors.push(String(e)));
    page.on('dialog', (d) => d.accept()); // "leave this page?" after a deliberate unsaved change
    if (username) {
        await page.goto(`${BASE}/login`);
        await page.locator('input[name="login"]').fill(username);
        await page.locator('input[name="password"]').fill(PASSWORD);
        await Promise.all([page.waitForURL((u) => !u.pathname.startsWith('/login')), page.getByRole('button', { name: 'Sign in' }).click()]);
    }
    return { context, page };
}

const callOnce = (page, path, options = {}) => page.evaluate(async ([p, o]) => {
    try { return { ok: true, body: await window.ub.api(p, o) }; } catch (e) { return { ok: false, status: e.status, message: e.message, errors: e.errors, body: e.body }; }
}, [path, options]);
async function call(page, path, options = {}) {
    await budget(page, 1);
    for (let attempt = 0; ; attempt += 1) {
        const result = await callOnce(page, path, options);
        if (result.status !== 429 || attempt >= 6) return result;
        await page.waitForTimeout(5000);
    }
}
const text = async (locator) => ((await locator.textContent()) || '').replace(/\s+/g, ' ').trim();
const toastText = (page) => page.locator('.ub-toast').last().textContent().catch(() => '');

async function go(page, path, ready) {
    await budget(page, 6);
    await page.goto(BASE + path);
    if (ready) await ready();
}
const listReady = (page) => page.waitForFunction(() => {
    const body = document.querySelector('[data-list-body]');
    return body && !body.closest('table').hasAttribute('aria-busy') && !body.querySelector('.ub-skeleton');
});
const productReady = (page) => page.waitForFunction(() => !document.querySelector('[data-product-form]')?.hasAttribute('aria-busy')
    && document.querySelector('[data-product-categories]')?.options.length > 1);
const supplierReady = (page) => page.waitForFunction(() => !document.querySelector('[data-supplier-form]')?.hasAttribute('aria-busy'));

// Saves the product form and waits for the server's answer (and its rendering), so the next step never
// races the save. Returns the HTTP status.
async function saveProduct(page) {
    await budget(page, 6);
    const [response] = await Promise.all([
        page.waitForResponse((r) => /\/api\/v1\/products(\/\d+)?$/.test(new URL(r.url()).pathname) && ['POST', 'PUT'].includes(r.request().method())),
        page.locator('[data-product-save]').click(),
    ]);
    await page.waitForTimeout(150);
    return response.status();
}

// ---------------------------------------------------------------- 1. Flows
const manager = await session('f1_manager');
let created = null;
{
    const { page } = manager;
    // List, search and filters
    await go(page, '/products', () => listReady(page));
    const all = (await call(page, 'products', { query: { per_page: 25 } })).body;
    check('list: rows equal the API first page', await page.locator('[data-list-body] tr').count() === all.data.length, `${await page.locator('[data-list-body] tr').count()} vs ${all.data.length}`);
    check('list: Code and Barcode columns show the API values', (await page.locator('[data-list-body] tr').first().locator('[data-field="code"]').textContent()) === (all.data[0].product_code || '–')
        && (await page.locator('[data-list-body] tr').first().locator('[data-field="barcode"]').textContent()) === (all.data[0].barcode || '–'));
    check('list: no Apply button (filters are live)', await page.getByRole('button', { name: 'Apply' }).count() === 0);
    await budget(page, 4);
    await page.locator('#products-q').pressSequentially('Primus', { delay: 40 });
    await page.waitForFunction(() => new URL(location.href).searchParams.get('q') === 'Primus');
    await listReady(page);
    check('live search: typing "Primus" (no Enter) finds one product and is kept in the URL', await page.locator('[data-list-body] tr').count() === 1
        && new URL(page.url()).searchParams.get('q') === 'Primus');
    const primus = (await call(page, 'products', { query: { q: 'Primus', per_page: 5 } })).body.data[0];
    check('live search: the row shows the code and barcode', (await text(page.locator('[data-list-body] tr [data-field="code"]'))) === primus.product_code
        && (await text(page.locator('[data-list-body] tr [data-field="barcode"]'))) === (primus.barcode || '–'));
    await budget(page, 3);
    await page.locator('#products-q').fill(primus.barcode || primus.product_code);
    await page.waitForFunction((v) => new URL(location.href).searchParams.get('q') === v, primus.barcode || primus.product_code);
    await listReady(page);
    check('live search: a barcode finds its product', await page.locator('[data-list-body] tr').count() === 1);
    check('search: the row shows stock in the base unit and the crate unit', /bottle/.test(await text(page.locator('[data-list-body] tr').first())));
    await page.getByRole('button', { name: 'Reset' }).click();
    await listReady(page);
    await budget(page, 3);
    await page.locator('#products-low').check();
    await listReady(page);
    const low = (await call(page, 'products', { query: { low: 1, per_page: 25 } })).body;
    check('low stock filter: rows equal the API and carry a Low or Out of stock badge', await page.locator('[data-list-body] tr').count() === low.data.length
        && (await page.locator('[data-list-body] tr').allTextContents()).every((t) => /Low|Out of stock/.test(t)) && new URL(page.url()).searchParams.get('low') === '1');
    await page.locator('#products-low').uncheck();
    const beers = (await call(page, 'categories', { query: { per_page: 100 } })).body.data.find((c) => c.name === 'Beers (test)');
    await budget(page, 3);
    await page.locator('#products-category').selectOption(String(beers.id));
    await listReady(page);
    const inBeers = (await call(page, 'products', { query: { category: beers.id, per_page: 25 } })).body.data.length;
    check('category filter: rows equal the API', await page.locator('[data-list-body] tr').count() === inBeers);
    check('list: no console errors', !page.errors.length, page.errors.join(' | '));

    // Refused input: nothing saved
    const before = (await call(page, 'products', { query: { per_page: 1 } })).body.meta.total;
    await go(page, '/products/new', () => page.waitForFunction(() => document.querySelector('[data-product-categories]')?.options.length > 1));
    await page.locator('#product-selling').fill('0');
    await saveProduct(page);
    await page.locator('#product-name[aria-invalid="true"]').waitFor();
    check('new product: refused fields are marked with the server messages', await page.locator('#product-selling[aria-invalid="true"]').count() === 1
        && await page.locator('#product-category[aria-invalid="true"]').count() === 1);
    check('new product: nothing was saved', (await call(page, 'products', { query: { per_page: 1 } })).body.meta.total === before);

    // Create with a crate (no price: base × units)
    const name = `F4a Lager ${RUN}`;
    await page.locator('#product-name').fill(name);
    await page.locator('#product-category').selectOption(String(beers.id));
    await page.locator('#product-purchase').fill('700');
    await page.locator('#product-selling').fill('1000');
    await page.locator('#product-min').fill('6');
    await page.locator('[data-product-unit-add]').click();
    const row = page.locator('[data-product-units] .ub-unit-row').first();
    check('new product: a new unit row proposes "crate"', (await row.locator('[data-unit="name"]').inputValue()) === 'crate');
    await row.locator('[data-unit="factor"]').fill('20');
    await saveProduct(page);
    await page.waitForURL(/\/products\/\d+$/);
    await productReady(page);
    const id = Number(new URL(page.url()).pathname.split('/').pop());
    created = (await call(page, `products/${id}`)).body.data;
    const crate = created.units.find((u) => u.unit_name === 'crate');
    check('new product: saved and opened on its page with a toast', created.name === name && /created/i.test(await toastText(page)));
    check('new product: crate of 20 priced at base × units (20,000)', crate && crate.conversion_factor === 20 && Number(crate.selling_price) === 20000, JSON.stringify(crate));
    check('new product: stock starts at 0 and is shown in the base unit', created.quantity_in_stock === 0 && (await text(page.locator('[data-product-stock]'))) === '0 bottle');

    // Edit: price, add a pack, then remove it
    await page.locator('#product-selling').fill('1100');
    await page.locator('[data-product-unit-add]').click();
    const pack = page.locator('[data-product-units] .ub-unit-row').nth(1);
    check('edit: the next new unit proposes "pack" (crate is taken)', (await pack.locator('[data-unit="name"]').inputValue()) === 'pack');
    await pack.locator('[data-unit="factor"]').fill('6');
    await pack.locator('[data-unit="price"]').fill('6000');
    await saveProduct(page);
    await page.waitForFunction(() => document.querySelectorAll('[data-product-units] .ub-unit-row').length === 2 && document.querySelector('[data-product-units] [data-unit="name"]:disabled'));
    let saved = (await call(page, `products/${id}`)).body.data;
    check('edit: price and the new pack are saved', Number(saved.selling_price) === 1100 && saved.units.some((u) => u.unit_name === 'pack' && u.conversion_factor === 6 && Number(u.selling_price) === 6000));
    // Units are listed by size (pack of 6 before the crate of 20): find the pack row by its value.
    const packIndex = await page.locator('[data-product-units] [data-unit="name"]').evaluateAll((selects) => selects.findIndex((s) => s.value === 'pack'));
    await page.locator('[data-product-units] .ub-unit-row').nth(packIndex).locator('[data-unit-remove]').click();
    await saveProduct(page);
    await page.waitForFunction(() => document.querySelectorAll('[data-product-units] .ub-unit-row').length === 1);
    saved = (await call(page, `products/${id}`)).body.data;
    check('edit: removing the pack deletes it and keeps the crate', !saved.units.some((u) => u.unit_name === 'pack') && saved.units.some((u) => u.unit_name === 'crate'), JSON.stringify(saved.units));

    // Duplicate unit refused
    await page.locator('[data-product-unit-add]').click();
    await page.locator('[data-product-units] .ub-unit-row').nth(1).locator('[data-unit="name"]').selectOption('crate');
    await page.locator('[data-product-units] .ub-unit-row').nth(1).locator('[data-unit="factor"]').fill('12');
    const duplicateStatus = await saveProduct(page);
    check('a duplicate unit is answered with 422', duplicateStatus === 422, duplicateStatus);
    await page.locator('[data-product-units-error]:not([hidden])').waitFor();
    check('a duplicate unit is refused with the server message under the units', /more than once/.test(await text(page.locator('[data-product-units-error]'))));
    await page.locator('[data-product-units] .ub-unit-row').nth(1).locator('[data-unit-remove]').click();

    // Conversion change (manager) recorded in the history
    await go(page, `/products/${id}`, () => productReady(page));
    await page.locator('[data-product-history-card]').waitFor();
    await page.getByRole('button', { name: 'Change a conversion' }).click();
    await page.locator('#conversion-unit').selectOption(String(crate.id));
    await page.locator('#conversion-factor').fill('24');
    await page.locator('#conversion-price').fill('22000');
    await page.locator('#conversion-reason').fill('Supplier crate now holds 24');
    await budget(page, 6);
    await page.locator('[data-product-conversion-form] [type="submit"]').click();
    await page.waitForFunction(() => document.querySelectorAll('[data-product-history] li').length >= 1);
    const history = (await call(page, 'product-units/history', { query: { limit: 50 } })).body.data.filter((h) => h.product_id === id);
    check('conversion: saved with its reason and shown in the history', history.length >= 1 && history[0].reason === 'Supplier crate now holds 24'
        && /24 at 22,000 RWF/.test(await text(page.locator('[data-product-history] li').first())), JSON.stringify(history[0]));
    saved = (await call(page, `products/${id}`)).body.data;
    check('conversion: the crate now holds 24 at 22,000 RWF', saved.units.some((u) => u.unit_name === 'crate' && u.conversion_factor === 24 && Number(u.selling_price) === 22000));
    await budget(page, 4);
    await page.locator('#conversion-unit').waitFor({ state: 'attached' });
    await page.getByRole('button', { name: 'Change a conversion' }).click();
    await page.locator('#conversion-unit').selectOption({ index: 0 });
    const baseFactor = page.locator('#conversion-factor');
    check('conversion: the base unit factor is fixed at 1', (await baseFactor.inputValue()) === '1' && await baseFactor.evaluate((el) => el.readOnly));
    await page.keyboard.press('Escape');

    // Deactivate, activate, then leave it inactive
    for (const [label, status] of [['Deactivate', 'inactive'], ['Activate', 'active'], ['Deactivate', 'inactive']]) {
        await page.locator('[data-product-toggle-open]').click();
        await budget(page, 4);
        await page.locator('[data-product-toggle-submit]').click();
        await page.waitForFunction((s) => document.querySelector('[data-product-status]')?.textContent === (s === 'active' ? 'Active' : 'Inactive'), status);
        const now = (await call(page, `products/${id}`)).body.data.status;
        check(`${label.toLowerCase()}: the product is ${status} on the server`, now === status, now);
    }
    check('product page: no console errors', !page.errors.length, page.errors.join(' | '));

    // Categories
    await go(page, '/products/categories', () => listReady(page));
    const catName = `F4a Snacks ${RUN}`;
    await page.getByRole('button', { name: 'New category' }).click();
    await page.locator('#category-name').fill(catName);
    await budget(page, 4);
    await page.locator('[data-category-form] [type="submit"]').click();
    await page.locator('[data-list-body] tr', { hasText: catName }).waitFor();
    const cat = (await call(page, 'categories', { query: { per_page: 100 } })).body.data.find((c) => c.name === catName);
    check('categories: a new category is saved and listed', !!cat && cat.status === 'active');
    await page.getByRole('button', { name: `Edit ${catName}` }).click();
    check('categories: Edit opens the dialog filled in', (await page.locator('#category-name').inputValue()) === catName);
    await page.locator('#category-description').fill(`Crisps and nuts ${RUN}`);
    await budget(page, 4);
    await page.locator('[data-category-form] [type="submit"]').click();
    await page.locator('[data-list-body] tr', { hasText: `Crisps and nuts ${RUN}` }).waitFor();
    check('categories: the edit is saved', (await call(page, `categories/${cat.id}`)).body.data.description === `Crisps and nuts ${RUN}`);
    await page.getByRole('button', { name: `Deactivate ${catName}` }).click();
    check('categories: deactivation names what happens', /no longer be offered/.test(await text(page.locator('[data-category-toggle-text]'))));
    await budget(page, 4);
    await page.locator('[data-category-toggle-submit]').click();
    await page.getByRole('button', { name: `Activate ${catName}` }).waitFor();
    check('categories: deactivated on the server', (await call(page, `categories/${cat.id}`)).body.data.status === 'inactive');
    check('categories: no console errors', !page.errors.length, page.errors.join(' | '));

    // Suppliers
    await go(page, '/suppliers', () => listReady(page));
    await page.getByRole('button', { name: 'New supplier' }).click();
    const supName = `F4a Depot ${RUN}`;
    await page.locator('#new-supplier-name').fill(supName);
    await page.locator('#new-supplier-phone').fill('12');
    await budget(page, 4);
    await page.locator('[data-supplier-new-form] [type="submit"]').click();
    await page.locator('#new-supplier-phone[aria-invalid="true"]').waitFor();
    check('suppliers: a refused phone is marked on its field', /Phone number is not valid|phone/i.test(await text(page.locator('#new-supplier-phone-error'))));
    await page.locator('#new-supplier-phone').fill('0788 123 456');
    await page.locator('#new-supplier-business').fill('Kicukiro Drinks Ltd (test)');
    await budget(page, 8);
    await Promise.all([page.waitForURL(/\/suppliers\/\d+$/), page.locator('[data-supplier-new-form] [type="submit"]').click()]);
    await supplierReady(page);
    const supId = Number(new URL(page.url()).pathname.split('/').pop());
    check('suppliers: the new supplier opens on its page', (await page.locator('#edit-supplier-name').inputValue()) === supName && /added/i.test(await toastText(page)));
    check('suppliers: totals start at zero', (await text(page.locator('[data-supplier-sum="purchase_count"]'))) === '0'
        && (await text(page.locator('[data-supplier-sum="outstanding"]'))) === '0 RWF');
    await page.locator('#edit-supplier-email').fill('orders@example.test');
    await budget(page, 4);
    await page.locator('[data-supplier-form] [type="submit"]').click();
    await page.waitForFunction(() => [...document.querySelectorAll('.ub-toast')].some((t) => /saved/i.test(t.textContent)));
    check('suppliers: the edit is saved', (await call(page, `suppliers/${supId}`)).body.data.email === 'orders@example.test');
    await page.locator('[data-supplier-toggle-open]').click();
    await budget(page, 4);
    await page.locator('[data-supplier-toggle-submit]').click();
    await page.waitForFunction(() => document.querySelector('[data-supplier-status]')?.textContent === 'Inactive');
    check('suppliers: deactivated on the server, and the status field keeps it on save', (await call(page, `suppliers/${supId}`)).body.data.status === 'inactive'
        && (await page.locator('[data-supplier-status-field]').inputValue()) === 'inactive');
    await go(page, '/suppliers?status=inactive', () => listReady(page));
    check('suppliers: the inactive filter lists it with a link', await page.locator('[data-list-body] a', { hasText: supName }).count() === 1
        && (await page.locator('[data-list-body] a', { hasText: supName }).getAttribute('href')) === `/suppliers/${supId}`);
    check('suppliers: no console errors', !page.errors.length, page.errors.join(' | '));

    // Bulk deactivate / activate (the owner's "bulk delete": records are never deleted, CLAUDE.md §9)
    const supRow = page.locator('[data-list-body] tr', { hasText: supName });
    await supRow.getByRole('checkbox', { name: `Select ${supName}` }).check();
    check('bulk: ticking a row shows the bar with the count', (await text(page.locator('[data-list-bulk-count]'))) === '1 supplier selected'
        && await page.locator('[data-list-bulk]').isVisible());
    await page.locator('[data-list-bulk-action="deactivate"]').click();
    check('bulk: deactivating an already inactive supplier changes nothing', /already inactive/.test(await text(page.locator('[data-list-bulk-text]')))
        && await page.locator('[data-list-bulk-submit]').isDisabled());
    await page.keyboard.press('Escape');
    await page.locator('[data-list-bulk-action="activate"]').click();
    check('bulk: the confirmation names the count and says nothing is deleted', /Activate 1 supplier\?/.test(await text(page.locator('[data-list-bulk-text]'))));
    await budget(page, 4);
    await page.locator('[data-list-bulk-submit]').click();
    await page.waitForFunction(() => [...document.querySelectorAll('.ub-toast')].some((t) => /1 supplier activated/.test(t.textContent)));
    check('bulk: activated on the server, the bar is gone after the reload', (await call(page, `suppliers/${supId}`)).body.data.status === 'active'
        && await page.locator('[data-list-bulk]').isHidden());
    await go(page, '/suppliers', () => listReady(page));
    const rowCount = await page.locator('[data-list-body] tr').count();
    await page.locator('[data-list-select-all]').check();
    check('bulk: select all ticks every row on the page', (await page.locator('[data-list-select]:checked').count()) === rowCount
        && (await text(page.locator('[data-list-bulk-count]'))) === `${rowCount} ${rowCount === 1 ? 'supplier' : 'suppliers'} selected`);
    await page.locator('[data-list-bulk-clear]').click();
    check('bulk: clear selection unticks all and focuses select all', (await page.locator('[data-list-select]:checked').count()) === 0
        && await page.evaluate(() => document.activeElement?.matches('[data-list-select-all]')));
    await page.locator('[data-list-body] tr', { hasText: supName }).getByRole('checkbox').check();
    await page.locator('[data-list-bulk-action="deactivate"]').click();
    check('bulk: deactivation says records stay in the history', /Nothing is deleted/.test(await text(page.locator('[data-list-bulk-text]'))));
    await budget(page, 4);
    await page.locator('[data-list-bulk-submit]').click();
    await page.waitForFunction(() => [...document.querySelectorAll('.ub-toast')].some((t) => /1 supplier deactivated/.test(t.textContent)));
    check('bulk: deactivated again on the server', (await call(page, `suppliers/${supId}`)).body.data.status === 'inactive');

    // Live local search (suppliers and categories have no API text search: searched in the page, no request)
    await go(page, '/suppliers', () => listReady(page));
    let calls = 0;
    const countCalls = (r) => { if (/\/api\/v1\/suppliers/.test(r.url())) calls += 1; };
    page.on('request', countCalls);
    await page.locator('#suppliers-q').pressSequentially(supName.slice(-9), { delay: 30 });
    await page.waitForFunction(() => document.querySelectorAll('[data-list-body] tr').length === 1);
    page.off('request', countCalls);
    check('suppliers: live search while typing finds the supplier without a request', (await text(page.locator('[data-list-body] tr'))).includes(supName) && calls === 0, `requests ${calls}`);
    check('suppliers: the search is kept in the URL', new URL(page.url()).searchParams.get('q') === supName.slice(-9));
    await page.locator('#suppliers-q').fill('no such supplier zzz');
    await page.locator('[data-list-empty]').waitFor();
    check('suppliers: no match shows the empty state and hides the pager', await page.locator('[data-list-pager]').isHidden());
    await go(page, '/products/categories', () => listReady(page));
    await page.locator('#categories-q').pressSequentially(catName.slice(-9), { delay: 30 });
    await page.waitForFunction(() => document.querySelectorAll('[data-list-body] tr').length === 1);
    check('categories: live search while typing finds the category', (await text(page.locator('[data-list-body] tr'))).includes(catName));

    // Supplier purchases: filters and pager
    await go(page, `/suppliers/${supId}`, () => supplierReady(page));
    check('supplier page: purchases have reference, status and date filters', await page.locator('#purchases-q, #purchases-status, #purchases-from, #purchases-to').count() === 4);
    check('supplier page: no purchases shows the empty state', await page.locator('[data-supplier-purchases-list] [data-list-empty]').isVisible());

    // Rows per page and the pager (always shown when there are rows)
    await budget(page, 6);
    await go(page, '/products?per_page=10', () => listReady(page));
    const total = (await call(page, 'products', { query: { per_page: 1 } })).body.meta.total;
    check('rows per page: the URL value is used (at most 10 rows)', (await page.locator('#products-per-page').inputValue()) === '10'
        && await page.locator('[data-list-body] tr').count() === Math.min(10, total));
    check('pager: shown at the foot of the table, even on one page', await page.locator('[data-list-pager]').isVisible()
        && (await text(page.locator('[data-list-page]'))) === `Showing 1–${Math.min(10, total)} of ${total} ${total === 1 ? 'product' : 'products'}`
        && (await page.locator('[data-list-pages] [aria-current="page"]').textContent()) === '1', await text(page.locator('[data-list-page]')));
    if (total > 10) {
        await budget(page, 4);
        await page.locator('[data-list-next]').click();
        await page.waitForFunction(() => new URL(location.href).searchParams.get('page') === '2');
        await listReady(page);
        check('pager: Next opens page 2 and marks it current', await page.locator('[data-list-body] tr').count() === Math.min(10, total - 10)
            && (await page.locator('[data-list-pages] [aria-current="page"]').textContent()) === '2');
        await budget(page, 3);
        await page.locator('[data-list-pages] button', { hasText: /^1$/ }).click();
        await page.waitForFunction(() => !new URL(location.href).searchParams.has('page'));
        await listReady(page);
        check('pager: a page number opens that page', (await page.locator('[data-list-pages] [aria-current="page"]').textContent()) === '1');
        await page.locator('#products-per-page').selectOption('50');
        await page.waitForFunction(() => new URL(location.href).searchParams.get('per_page') === '50');
        await listReady(page);
        check('rows per page: 50 starts again on page 1 and loads up to 50 rows', await page.locator('[data-list-body] tr').count() === Math.min(50, total)
            && !new URL(page.url()).searchParams.has('page'));
    } else {
        check('pager: Previous and Next are disabled on a single page', await page.locator('[data-list-prev]').isDisabled() && await page.locator('[data-list-next]').isDisabled());
    }
    check('bulk and rows per page: no console errors', !page.errors.length, page.errors.join(' | '));
}

const stockManager = await session('f1_stock');
{
    const { page } = stockManager;
    await go(page, `/products/${created.id}`, () => productReady(page));
    check('stock manager: the product page has no conversion part', await page.locator('[data-product-history-card], #product-conversion').count() === 0);
    await page.locator('#product-min').fill('8');
    await saveProduct(page);
    await page.waitForFunction(() => [...document.querySelectorAll('.ub-toast')].some((t) => /saved/i.test(t.textContent)));
    check('stock manager: may edit a product', (await call(page, `products/${created.id}`)).body.data.min_stock === 8);
    const refused = await call(page, `product-units/${created.units.find((u) => u.unit_name === 'crate').id}/conversion`, { method: 'PUT', body: { factor: '24', price: '1', reason: 'x' } });
    check('stock manager: the API refuses a conversion change (403)', refused.status === 403, refused.status);
    check('stock manager: no console errors', !page.errors.length, page.errors.join(' | '));
}

{
    const { context, page } = await session('f1_cashier');
    const response = await page.goto(`${BASE}/products`);
    check('cashier gets the 403 page on /products', response.status() === 403);
    check('cashier gets the 403 page on /suppliers', (await page.goto(`${BASE}/suppliers`)).status() === 403);
    await context.close();
}

// ---------------------------------------------------------------- 2. Matrix (manager, theme "system")
const matrix = [];
const state = await manager.context.storageState();
const primus = (await call(manager.page, 'products', { query: { q: 'Primus 72cl' } })).body.data[0].id;
const anySupplier = (await call(manager.page, 'suppliers', { query: { per_page: 1 } })).body.data[0].id;
const PAGES = {
    products: ['/products', listReady], product: [`/products/${primus}`, productReady], 'new-product': ['/products/new', null],
    categories: ['/products/categories', listReady], suppliers: ['/suppliers', listReady], supplier: [`/suppliers/${anySupplier}`, supplierReady],
};
for (const [name, [path, ready]] of Object.entries(PAGES)) {
    for (const theme of THEMES) {
        for (const width of WIDTHS) {
            const { context, page } = await session(null, { viewport: { width, height: 900 }, colorScheme: theme, storageState: state }, 'f1_manager');
            await budget(page, 6);
            await page.goto(BASE + path, { waitUntil: 'networkidle' });
            if (ready) await ready(page);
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
            if (SHOTS && SHOT_WIDTHS.has(width)) await page.screenshot({ path: `${SHOTS}/${name}-${width}-${theme}.jpg`, type: 'jpeg', quality: 70, fullPage: true });
            await context.close();
        }
    }
}

// ---------------------------------------------------------------- 3. Keyboard (manager)
{
    const { page } = manager;
    const focused = () => page.evaluate(() => {
        const el = document.activeElement;
        const style = getComputedStyle(el);
        return { id: el.id, unit: el.dataset.unit || '', text: (el.textContent || '').trim(), ring: style.boxShadow !== 'none' || style.outlineStyle !== 'none' };
    });
    await go(page, '/products/new', () => page.waitForFunction(() => document.querySelector('[data-product-categories]')?.options.length > 1));
    await page.locator('#product-name').focus();
    let f = await focused();
    check('kbd: the name field takes focus with a visible ring', f.id === 'product-name' && f.ring, JSON.stringify(f));
    await page.keyboard.press('Tab');
    check('kbd: Tab moves to the category', (await focused()).id === 'product-category');
    await page.locator('[data-product-unit-add]').focus();
    await page.keyboard.press('Enter');
    f = await focused();
    check('kbd: Enter on "Add a selling unit" adds a row and focuses its unit', f.unit === 'name', JSON.stringify(f));
    await go(page, '/products/categories', () => listReady(page));
    await page.getByRole('button', { name: 'New category' }).focus();
    await page.keyboard.press('Enter');
    check('kbd: Enter opens the category dialog with focus on the name', (await focused()).id === 'category-name');
    await page.keyboard.press('Escape');
    await page.waitForFunction(() => !document.getElementById('category-dialog').open);
    check('kbd: Escape closes the dialog', true);
    if (SHOTS) await page.screenshot({ path: `${SHOTS}/keyboard-categories.jpg`, type: 'jpeg', quality: 70 });
}

await browser.close();

for (const c of checks) console.log(`${c.ok ? 'PASS' : 'FAIL'} ${c.name}${c.detail && !c.ok ? ` -- ${c.detail.slice(0, 300)}` : ''}`);
for (const r of matrix) {
    console.log(`${r.ok ? 'PASS' : 'FAIL'} ${r.name.padEnd(11)} ${r.theme.padEnd(5)} ${String(r.width).padStart(4)}px scroll=${r.scroll} axe=[${r.axe.join('; ')}]`
        + (r.actual !== r.theme ? ` theme=${r.actual}` : '') + (r.offenders.length ? ` overflow=${r.offenders.join(',')}` : '')
        + (r.errors.length ? ` errors=${r.errors.length}: ${r.errors[0].slice(0, 160)}` : ''));
}
if (SHOTS) writeFileSync(`${SHOTS}/results.json`, JSON.stringify({ checks, matrix }, null, 2));
const passed = checks.filter((c) => c.ok).length;
const mPassed = matrix.filter((r) => r.ok).length;
console.log(`flows+keyboard: ${passed}/${checks.length} passed; matrix: ${mPassed}/${matrix.length} passed`);
process.exit(passed === checks.length && mPassed === matrix.length ? 0 : 1);
