// F4b browser review (D-083) against a server on the THROWAWAY database umucyo_f1_browser_test
// (accounts from f1-seed.php). Never point it at umucyo_dev or real data.
//
//   node tests/Browser/f4b-inventory-purchases.mjs http://localhost:8001 [screenshot-dir]
//
// 0. Seed: the F2a seed (categories, products with units, stock, customers, an open cash session)
//    by running f2a-pos-sales.mjs --seed-only through the real API, then a review supplier and four
//    purchases (draft, confirmed and paid, confirmed and part paid, confirmed then cancelled) so
//    the list and the purchase page show every state. Rows stay; nothing is deleted.
// 1. Pages: /inventory, /inventory/movements, /inventory/adjustments, /purchases, /purchases/new,
//    a draft purchase, a paid purchase and the printed invoice. Screenshots at the standard widths
//    in both themes, plus the adjustment and payment dialogs open.
// 2. Matrix: axe + overflow + console/CSP errors on the eight pages (8 widths x 2 themes).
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

// ---------------------------------------------------------------- 0. Data for the review (owner)
const owner = await session('f1_owner');
const ownerPage = owner.page;
const today = new Date().toISOString().slice(0, 10);

const supplier = (await call(ownerPage, 'suppliers', { method: 'POST', body: { name: `Review Supplier ${RUN}`, status: 'active' } })).body?.data;
check('seed: a supplier for the purchases', !!supplier?.id, JSON.stringify(supplier));

const productRows = (await call(ownerPage, 'products', { query: { status: 'active', per_page: 100 } })).body?.data || [];
const lines = productRows.filter((p) => (p.units || []).length).slice(0, 2).map((p) => ({
    product_id: p.id, unit_id: p.units[0].id, quantity: '3', unit_cost: p.purchase_price || p.units[0].selling_price,
}));
check('seed: two products for the purchase lines', lines.length === 2, JSON.stringify(productRows.map((p) => p.name)));

const makePurchase = async (amountPaid, notes) => {
    const body = {
        supplier_id: supplier.id, purchase_date: today, notes, amount_paid: amountPaid, payment_method: 'cash',
        items: lines.map((l) => ({ ...l })),
    };
    const response = await call(ownerPage, 'purchases', { method: 'POST', body });
    return response.body?.data ?? { error: response.message, errors: response.errors };
};

const draft = await makePurchase('0', `Review draft ${RUN}`);
check('seed: a draft purchase', !!draft.id && draft.status === 'pending', JSON.stringify(draft).slice(0, 300));

const paid = await makePurchase('0', `Review paid ${RUN}`);
let paidAfter = paid;
if (paid.id) {
    await call(ownerPage, `purchases/${paid.id}/confirm`, { method: 'POST', body: {} });
    const owed = (await call(ownerPage, `purchases/${paid.id}`)).body?.data?.balance ?? '0';
    paidAfter = (await call(ownerPage, `purchases/${paid.id}/pay`, { method: 'POST', body: { amount: owed, payment_method: 'cash' } })).body?.data ?? paid;
}
check('seed: a confirmed and fully paid purchase', String(paidAfter?.balance) === '0.00' || Number(paidAfter?.balance) === 0, JSON.stringify(paidAfter).slice(0, 300));

const part = await makePurchase('0', `Review part paid ${RUN}`);
if (part.id) await call(ownerPage, `purchases/${part.id}/confirm`, { method: 'POST', body: {} });

const cancelled = await makePurchase('0', `Review cancelled ${RUN}`);
if (cancelled.id) {
    await call(ownerPage, `purchases/${cancelled.id}/confirm`, { method: 'POST', body: {} });
    await call(ownerPage, `purchases/${cancelled.id}/cancel`, { method: 'POST', body: { reason: 'Delivered to the wrong branch' } });
}
check('seed: a cancelled purchase', !!cancelled.id, `${cancelled.error || ''} ${JSON.stringify(cancelled.errors || {})}`);

// ---------------------------------------------------------------- 1. Pages, dialogs and shots
const waitList = (page) => page.waitForFunction(() => !document.querySelector('[aria-busy="true"] .ub-skeleton, .ub-skeleton') && document.querySelectorAll('tbody tr').length > 0);
const state = await owner.context.storageState();

const shot = async (name, width, theme) => {
    if (!SHOTS) return;
    const { context, page } = await session(null, { viewport: { width, height: 1000 }, colorScheme: theme, storageState: state }, 'f1_owner');
    await page.goto(BASE + name, { waitUntil: 'networkidle' });
    await page.screenshot({ path: `${SHOTS}/${name.replace(/\W+/g, '-')}-${width}-${theme}.jpg`, type: 'jpeg', quality: 72, fullPage: true });
    await context.close();
};

const pagePaths = {
    inventory: '/inventory',
    movements: '/inventory/movements',
    adjustments: '/inventory/adjustments',
    purchases: '/purchases',
    'purchases-new': '/purchases/new',
    'purchase-draft': draft.id ? `/purchases/${draft.id}` : null,
    'purchase-paid': paid.id ? `/purchases/${paid.id}` : null,
    'purchase-invoice': paid.id ? `/purchases/${paid.id}/invoice` : null,
};

// The dialogs, at the sizes where they are most likely to break.
for (const [width, theme] of [[1440, 'light'], [390, 'light'], [1440, 'dark']]) {
    const { context, page } = await session(null, { viewport: { width, height: 1000 }, colorScheme: theme, storageState: state }, 'f1_owner');
    await page.goto(`${BASE}/inventory`, { waitUntil: 'networkidle' });
    await page.getByRole('button', { name: 'New adjustment' }).click();
    await page.waitForFunction(() => document.querySelector('dialog[open]'));
    if (SHOTS) await page.screenshot({ path: `${SHOTS}/dialog-adjust-${width}-${theme}.jpg`, type: 'jpeg', quality: 72 });
    await page.keyboard.press('Escape');
    if (paid.id) {
        await page.goto(`${BASE}/purchases/${paid.id}`, { waitUntil: 'networkidle' });
        check(`purchase page: no payment button once fully paid (${width})`, !(await page.locator('[data-purchase-pay-open]').isVisible().catch(() => false)));
    }
    if (draft.id) {
        await page.goto(`${BASE}/purchases/${draft.id}`, { waitUntil: 'networkidle' });
        await page.locator('[data-purchase-pay-open]').click();
        await page.waitForFunction(() => document.querySelector('dialog[open]'));
        if (SHOTS) await page.screenshot({ path: `${SHOTS}/dialog-pay-${width}-${theme}.jpg`, type: 'jpeg', quality: 72 });
    }
    await context.close();
}

// ---------------------------------------------------------------- 2. Matrix (owner, theme explicit)
const matrix = [];
const OVERFLOW_OK = '.ub-table-wrap, .ub-invoice__scroll, .ub-chips, .ub-tabs__list, .ub-visually-hidden, dialog:not([open]), .ub-sidebar, [hidden]';
for (const [name, path] of Object.entries(pagePaths)) {
    if (!path) continue;
    for (const theme of THEMES) {
        for (const width of WIDTHS) {
            const { context, page } = await session(null, { viewport: { width, height: 1000 }, colorScheme: theme, storageState: state }, 'f1_owner');
            await budget(page, 6);
            const response = await page.goto(BASE + path, { waitUntil: 'networkidle' });
            const actual = await page.evaluate(() => document.documentElement.dataset.theme);
            const overflow = await page.evaluate((ok) => {
                const w = document.documentElement.clientWidth;
                const offenders = [...document.querySelectorAll('body *')].filter((el) => {
                    const r = el.getBoundingClientRect();
                    if (r.width === 0 || r.right <= w + 1) return false;
                    return !el.closest(ok);
                }).slice(0, 5).map((el) => `${el.tagName.toLowerCase()}.${[...el.classList].join('.')}`);
                return { scrollWidth: document.documentElement.scrollWidth, width: w, offenders };
            }, OVERFLOW_OK);
            const axe = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
            const serious = axe.violations.filter((v) => ['serious', 'critical'].includes(v.impact));
            const expected = name === 'purchase-invoice' ? 'light' : theme; // the printable invoice is always light (x-layouts.print)
            const ok = response.status() === 200 && actual === expected && overflow.scrollWidth <= overflow.width
                && !overflow.offenders.length && !serious.length && !page.errors.length;
            matrix.push({ name, theme, width, ok, status: response.status(), actual, scroll: overflow.scrollWidth, offenders: overflow.offenders,
                axe: axe.violations.map((v) => `${v.impact}: ${v.id} (${v.nodes.length}) ${v.nodes[0]?.target?.[0] ?? ''}`), errors: page.errors });
            if (SHOTS && SHOT_WIDTHS.has(width)) await page.screenshot({ path: `${SHOTS}/${name}-${width}-${theme}.jpg`, type: 'jpeg', quality: 72, fullPage: true });
            await context.close();
        }
    }
}

await browser.close();

for (const c of checks) console.log(`${c.ok ? 'PASS' : 'FAIL'} ${c.name}${c.detail && !c.ok ? ` -- ${c.detail.slice(0, 400)}` : ''}`);
for (const r of matrix) {
    console.log(`${r.ok ? 'PASS' : 'FAIL'} ${r.name.padEnd(17)} ${r.theme.padEnd(5)} ${String(r.width).padStart(4)}px status=${r.status} scroll=${r.scroll} axe=[${r.axe.join('; ')}]`
        + (r.actual !== (r.name === 'purchase-invoice' ? 'light' : r.theme) ? ` theme=${r.actual}` : '') + (r.offenders.length ? ` overflow=${r.offenders.join(',')}` : '')
        + (r.errors.length ? ` errors=${r.errors.length}: ${r.errors[0].slice(0, 160)}` : ''));
}
if (SHOTS) writeFileSync(`${SHOTS}/results.json`, JSON.stringify({ checks, matrix }, null, 2));
const passed = checks.filter((c) => c.ok).length;
const mPassed = matrix.filter((r) => r.ok).length;
console.log(`seed+dialogs: ${passed}/${checks.length} passed; matrix: ${mPassed}/${matrix.length} passed`);
process.exit(passed === checks.length && mPassed === matrix.length ? 0 : 1);
