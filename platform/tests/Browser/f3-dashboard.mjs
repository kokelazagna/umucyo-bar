// F3 browser checks (D-074/D-075) against a server on the THROWAWAY database umucyo_f1_browser_test
// (accounts from f1-seed.php). Never point it at umucyo_dev or real data.
//
//   node tests/Browser/f3-dashboard.mjs http://localhost:8001 [screenshot-dir]
//
// 0. Seed: the F2a seed (products, stock targets with low stock, customers, open cash session) by
//    running f2a-pos-sales.mjs --seed-only, then one cash sale through POST /api/v1/sales, so today
//    always has a completed sale.
// 1. Flows: every figure on screen equals the API answer for each period; period chips and the URL;
//    the 7-day chart; recent sales and their link; low stock; stock; open tabs equal the floor; cash
//    session closed → "Open cash session" → open; refresh; load error → retry; offline keeps the
//    figures; blocks per role (owner, manager, cashier, stock manager).
// 2. Matrix: axe + overflow + console/CSP errors for each role's dashboard (8 widths × 2 themes).
// 3. Keyboard: period chips by keyboard, focus visible, links reachable.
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
const PERIODS = ['today', 'yesterday', 'this_week', 'this_month'];

execFileSync(process.execPath, [fileURLToPath(new URL('./f2a-pos-sales.mjs', import.meta.url)), BASE, '--seed-only'], { stdio: 'inherit' });

const browser = await chromium.launch();
const checks = [];
const check = (name, ok, detail = '') => { checks.push({ name, ok: !!ok, detail: String(detail ?? '') }); };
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
        if (page.expectNetErrors && /net::ERR_(FAILED|INTERNET_DISCONNECTED)/.test(m.text())) return; // deliberate abort/offline steps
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
const key = () => `f3-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;

// Display formats of resources/js/lib/format.js (en-US grouping, whole RWF).
const whole = new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 });
const num = (v) => whole.format(Number(v) || 0);
const rwf = (v) => `${num(v)} RWF`;
const text = async (locator) => ((await locator.textContent()) || '').replace(/\s+/g, ' ').trim();

async function openDashboard(page, path = '/') {
    await budget(page, 6);
    await page.goto(BASE + path);
    await page.waitForFunction(() => !document.querySelector('[data-dash-body]')?.hasAttribute('aria-busy') && document.querySelector('[data-dash-updated]')?.textContent);
}

/** Compare every figure on screen with the API answer for the period (manager and owner). */
async function figuresMatch(page, period) {
    const api = (await call(page, 'dashboard', { query: { period } })).body.data;
    const f = api.figures;
    const problems = [];
    for (const k of ['sales', 'gross', 'expenses', 'net']) {
        const shown = await text(page.locator(`[data-dash-figure="${k}"] [data-field="value"]`));
        if (shown !== num(f[k])) problems.push(`${k}: ${shown} ≠ ${num(f[k])}`);
    }
    for (const k of ['cash', 'purchases', 'debts']) {
        const shown = await text(page.locator(`[data-dash-more="${k}"]`));
        if (shown !== rwf(f[k])) problems.push(`${k}: ${shown} ≠ ${rwf(f[k])}`);
    }
    const note = await text(page.locator('[data-dash-figure="sales"] [data-field="note"]'));
    if (Number(f.sales_n) && !note.startsWith(`${num(f.sales_n)} completed`)) problems.push(`count note: ${note}`);
    if (!Number(f.sales_n) && note !== 'No completed sales in this period') problems.push(`empty note: ${note}`);
    const pressed = await page.locator('[data-dash-periods] [aria-pressed="true"]').getAttribute('data-period');
    if (pressed !== period) problems.push(`chip ${pressed}`);
    if (api.period.key !== period) problems.push(`api period ${api.period.key}`);
    return { ok: !problems.length, problems, api };
}

// ---------------------------------------------------------------- 0. Seed: one cash sale today
const cashier = await session('f1_cashier');
{
    const { page } = cashier;
    const fanta = (await call(page, 'pos/products', { query: { q: 'Fanta Orange 30cl' } })).body.data.find((p) => p.name === 'Fanta Orange 30cl');
    const unit = fanta.units[0];
    const sale = await call(page, 'sales', { method: 'POST', body: {
        client_id: key(), items: [{ product_id: fanta.id, unit_id: unit.id, quantity: '1' }], payments: [{ method: 'cash', amount: String(unit.price ?? fanta.price ?? 600) }],
    } });
    if (!sale.ok) throw new Error(`seed sale: ${sale.message} ${JSON.stringify(sale.errors || {})}`);
    console.log('Seeded one cash sale through /api/v1.');
}

// ---------------------------------------------------------------- 1. Flows
const owner = await session('f1_owner');
{
    const { page } = owner;
    await openDashboard(page);
    check('owner: the dashboard replaces the F1 home (no workspace table)', await page.locator('[data-ub-dashboard]').count() === 1 && await page.getByText('Your workspace').count() === 0);
    check('owner: the Home navigation item is current', await page.locator('.ub-sidebar [aria-current="page"]', { hasText: 'Home' }).count() === 1);

    const today = await figuresMatch(page, 'today');
    check('owner: today\'s figures equal the API answer', today.ok, today.problems.join('; '));
    check('owner: today has the seeded completed sale', Number(today.api.figures.sales_n) >= 1, today.api.figures.sales_n);
    check('owner: the period dates are written out', /\d{4}/.test(await text(page.locator('[data-dash-range]'))));

    for (const period of ['this_week', 'this_month', 'yesterday']) {
        await budget(page, 4);
        const label = { this_week: 'This week', this_month: 'This month', yesterday: 'Yesterday' }[period];
        await Promise.all([page.waitForResponse((r) => r.url().includes(`/api/v1/dashboard?period=${period}`)), page.getByRole('button', { name: label, exact: true }).click()]);
        await page.waitForFunction(() => !document.querySelector('[data-dash-body]')?.hasAttribute('aria-busy'));
        const result = await figuresMatch(page, period);
        check(`owner: ${period} figures equal the API answer`, result.ok, result.problems.join('; '));
        check(`owner: ${period} is kept in the URL`, new URL(page.url()).searchParams.get('period') === period);
    }
    await openDashboard(page, '/?period=this_month');
    const reloaded = await figuresMatch(page, 'this_month');
    check('owner: a reload keeps the period from the URL', reloaded.ok, reloaded.problems.join('; '));
    await page.getByRole('button', { name: 'Today', exact: true }).click();
    await page.waitForFunction(() => !document.querySelector('[data-dash-body]')?.hasAttribute('aria-busy'));
    check('owner: Today removes the period from the URL', !new URL(page.url()).searchParams.has('period'));

    const api = (await call(page, 'dashboard')).body.data;
    const values = await page.locator('[data-dash-chart]').getAttribute('data-values');
    check('owner: the chart shows the API\'s 7 days', values === api.chart.map((b) => b.value).join(','), `${values} vs ${api.chart.map((b) => b.value)}`);
    const hidden = await page.locator('[data-dash-chart] table tbody tr').allTextContents();
    check('owner: the chart has an accessible table with 7 rows in RWF', hidden.length === 7 && hidden.every((r) => r.includes('RWF')), hidden.join(' | '));
    const bars = await page.locator('[data-dash-chart] rect.ub-chart__bar').count();
    check('owner: 7 bars, starting at zero', bars === 7 && (await text(page.locator('[data-dash-chart] .ub-chart__axis--zero'))) === '0');

    const rows = page.locator('[data-dash-recent] tr');
    check('owner: recent sales match the API (count and first receipt)', await rows.count() === api.recent_sales.length
        && await text(rows.first().locator('[data-field="receipt"]')) === api.recent_sales[0].receipt_no, `${await rows.count()} vs ${api.recent_sales.length}`);
    const statuses = await page.locator('[data-dash-recent] [data-slot="status"]').allTextContents();
    check('owner: every recent sale has a status in words', statuses.every((s) => /Completed|Cancelled|On credit|Open tab/.test(s)), statuses.join(','));
    check('owner: low stock count matches the API', (await text(page.locator('[data-dash-low-count]'))) === (api.low_stock.count ? `${num(api.low_stock.count)} low` : 'None low'));
    check('owner: low stock lists the API items', (await page.locator('[data-dash-low] .ub-dash__item').count()) >= api.low_stock.items.length
        && (api.low_stock.items.length === 0 || (await text(page.locator('[data-dash-low] .ub-dash__item').first())).includes(api.low_stock.items[0].name)));
    check('owner: stock value, products and units match the API', (await text(page.locator('[data-dash-stock="value"]'))) === rwf(api.stock.value)
        && (await text(page.locator('[data-dash-stock="products"]'))) === num(api.stock.products) && (await text(page.locator('[data-dash-stock="units"]'))) === num(api.stock.units));
    // Money in the period: four coloured columns and a legend with each name and API value as text.
    const legend = (await page.locator('[data-dash-flow] .ub-chart__legend li').allTextContents()).map((t) => t.replace(/\s+/g, ' ').trim());
    const wanted = [['Sales', api.figures.sales], ['Cash received', api.figures.cash], ['Purchases', api.figures.purchases], ['Expenses', api.figures.expenses]].map(([n, v]) => `${n}${rwf(v)}`);
    check('owner: money chart has 4 coloured columns and a legend matching the API', (await page.locator('[data-dash-flow] rect.ub-chart__bar--1, [data-dash-flow] rect.ub-chart__bar--4').count()) === 2
        && legend.length === 4 && legend.every((t, i) => t.replace(/ /g, '') === wanted[i].replace(/ /g, '')), legend.join(' | '));
    // Products per category: a donut (at most five slices) or bars, one per category with products.
    check('owner: categories match the API', (await page.locator('[data-dash-categories] .ub-donut__item, [data-dash-categories] .ub-chart__bar').count()) === Math.min(10, api.categories.filter((c) => Number(c.total) > 0).length));

    const tables = (await call(page, 'tables')).body.data.filter((t) => t.session_id);
    check('owner: open tabs equal the floor', (await text(page.locator('[data-dash-tabs]'))) === num(tables.length), `${await text(page.locator('[data-dash-tabs]'))} vs ${tables.length}`);

    // Recent sale link
    if (api.recent_sales.length) {
        await budget(page, 6);
        await Promise.all([page.waitForURL(/\/sales\/\d+$/), rows.first().locator('a').click()]);
        check('owner: a recent sale opens its detail', new URL(page.url()).pathname === `/sales/${api.recent_sales[0].id}`);
    }

    // Refresh button → one new dashboard request
    await openDashboard(page);
    await budget(page, 4);
    const [refreshed] = await Promise.all([page.waitForResponse((r) => r.url().includes('/api/v1/dashboard')), page.locator('[data-dash-refresh]').first().click()]);
    check('owner: Refresh reloads the figures', refreshed.ok());

    // Load error → error state → retry
    page.expectNetErrors = true;
    await page.route('**/api/v1/dashboard*', (route) => route.abort());
    await budget(page, 6);
    await page.goto(BASE + '/');
    await page.locator('[data-dash-error]').waitFor({ state: 'visible' });
    check('owner: a failed load shows the error state, not empty figures', await page.locator('[data-dash-body]').isHidden());
    await page.unroute('**/api/v1/dashboard*');
    await page.locator('[data-dash-error] [data-dash-refresh]').click();
    await page.waitForFunction(() => !document.querySelector('[data-dash-body]')?.hidden && document.querySelector('[data-dash-updated]')?.textContent);
    check('owner: Try again loads the dashboard', await page.locator('[data-dash-error]').isHidden());

    // Offline keeps the figures
    const before = await text(page.locator('[data-dash-figure="sales"] [data-field="value"]'));
    await owner.context.setOffline(true);
    await page.waitForFunction(() => !document.querySelector('[data-dash-offline]')?.hidden);
    check('owner: offline keeps the last figures and says from when', (await text(page.locator('[data-dash-figure="sales"] [data-field="value"]'))) === before
        && /\d{2}:\d{2}/.test(await text(page.locator('[data-dash-offline]'))));
    check('owner: offline disables Refresh', await page.locator('[data-dash-refresh]').first().isDisabled());
    await owner.context.setOffline(false);
    await page.waitForFunction(() => document.querySelector('[data-dash-offline]')?.hidden);
    check('owner: back online hides the offline message', true);
    page.expectNetErrors = false;
    check('owner: no console errors', !page.errors.length, page.errors.join(' | '));
}

// Cash session: closed → the dashboard offers to open one → open
{
    const { page } = cashier;
    const current = await call(page, 'cash/sessions/current');
    if (current.body.data) {
        const closed = await call(page, `cash/sessions/${current.body.data.id}/close`, { method: 'POST', body: { counted: String(current.body.summary.expected), notes: 'F3 browser test' } });
        if (!closed.ok) throw new Error(`close session: ${closed.message}`);
    }
    await openDashboard(page);
    check('cashier: no open session is said in words', (await text(page.locator('[data-dash-cash-text]'))).startsWith('No cash session is open'));
    await budget(page, 4);
    await page.locator('[data-dash-cash-open]').click();
    await page.locator('#pos-open-session').waitFor({ state: 'visible' });
    await page.waitForFunction(() => document.querySelector('#pos-opening')?.value !== '');
    check('cashier: the dialog suggests the last closing amount', (await page.locator('#pos-opening').inputValue()) !== '');
    await page.locator('#pos-opening').fill('15000');
    await page.locator('#pos-open-session-form [type="submit"]').click();
    await page.waitForFunction(() => document.querySelector('[data-dash-cash-text]')?.dataset.open === '1');
    check('cashier: opening a session from the dashboard shows it open', (await text(page.locator('[data-dash-cash-text]'))).startsWith('Open since')
        && await page.locator('[data-dash-cash-open]').isHidden());
    const now = (await call(page, 'cash/sessions/current')).body.data;
    check('cashier: the session is really open on the server', !!now && String(now.opening_balance).startsWith('15000'), JSON.stringify(now));

    // Cashier blocks
    check('cashier: no money figures, period chips or chart', await page.locator('[data-dash-periods], [data-dash-figure], [data-dash-chart], [data-dash-more]').count() === 0);
    check('cashier: no stock value', await page.locator('[data-dash-stock="value"]').count() === 0);
    check('cashier: recent sales and open tabs are shown', await page.locator('[data-dash-recent]').count() === 1 && await page.locator('[data-dash-tabs]').count() === 1);
    check('cashier: New sale and Tables actions', await page.getByRole('link', { name: 'New sale' }).count() === 1 && await page.getByRole('link', { name: 'Tables', exact: true }).count() === 1);
    const api = (await call(page, 'dashboard')).body.data;
    check('cashier: the API sends no money figures either', api.figures === null && api.chart === null && !('value' in api.stock));
    check('cashier: no console errors', !page.errors.length, page.errors.join(' | '));
}

const manager = await session('f1_manager');
{
    const { page } = manager;
    await openDashboard(page);
    const result = await figuresMatch(page, 'today');
    check('manager: figures equal the API answer', result.ok, result.problems.join('; '));
    check('manager: stock value and open tabs shown', await page.locator('[data-dash-stock="value"]').count() === 1 && await page.locator('[data-dash-tabs]').count() === 1);
}

const stock = await session('f1_stock');
{
    const { page } = stock;
    await openDashboard(page);
    check('stock manager: stock value, low stock and categories shown', await page.locator('[data-dash-stock="value"]').count() === 1
        && await page.locator('[data-dash-low]').count() === 1 && await page.locator('[data-dash-categories]').count() === 1);
    check('stock manager: no money, sales, tabs, New sale or open-session button', await page.locator('[data-dash-periods], [data-dash-figure], [data-dash-recent], [data-dash-tabs], [data-dash-cash-open]').count() === 0
        && await page.getByRole('link', { name: 'New sale' }).count() === 0);
    const api = (await call(page, 'dashboard')).body.data;
    check('stock manager: stock value equals the API', (await text(page.locator('[data-dash-stock="value"]'))) === rwf(api.stock.value));
    check('stock manager: the cash session status is shown in words', /^(Open since|No cash session is open)/.test(await text(page.locator('[data-dash-cash-text]'))));
    check('stock manager: no console errors', !page.errors.length, page.errors.join(' | '));
}

// ---------------------------------------------------------------- 2. Matrix (each role, theme "system")
const matrix = [];
const ROLES = { owner, cashier, stock };
for (const [name, member] of Object.entries(ROLES)) {
    const state = await member.context.storageState();
    for (const theme of THEMES) {
        for (const width of WIDTHS) {
            const { context, page } = await session(null, { viewport: { width, height: 900 }, colorScheme: theme, storageState: state }, member.page.user);
            await openDashboard(page);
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
            if (SHOTS && (SHOT_WIDTHS.has(width) && (name === 'owner' || width === 1440))) {
                await page.screenshot({ path: `${SHOTS}/${name}-${width}-${theme}.jpg`, type: 'jpeg', quality: 70, fullPage: true });
            }
            await context.close();
        }
    }
}

// ---------------------------------------------------------------- 3. Keyboard (owner)
{
    const { page } = owner;
    await openDashboard(page);
    const focused = () => page.evaluate(() => {
        const el = document.activeElement;
        const style = getComputedStyle(el);
        return { period: el.dataset.period || '', text: (el.textContent || '').trim(), ring: style.boxShadow !== 'none' || style.outlineStyle !== 'none' };
    });
    await page.locator('body').click({ position: { x: 5, y: 5 } }).catch(() => {});
    await page.locator('[data-dash-periods] [data-period="today"]').focus();
    let f = await focused();
    check('kbd: the period chip takes focus with a visible ring', f.period === 'today' && f.ring, JSON.stringify(f));
    await page.keyboard.press('Tab');
    f = await focused();
    check('kbd: Tab moves to the next period', f.period === 'yesterday', JSON.stringify(f));
    await page.keyboard.press('Tab');
    await budget(page, 4);
    await Promise.all([page.waitForResponse((r) => r.url().includes('period=this_week')), page.keyboard.press('Enter')]);
    await page.waitForFunction(() => !document.querySelector('[data-dash-body]')?.hasAttribute('aria-busy'));
    check('kbd: Enter on "This week" selects it', (await page.locator('[data-dash-periods] [aria-pressed="true"]').getAttribute('data-period')) === 'this_week');
    let reached = false;
    for (let guard = 0; guard < 40 && !reached; guard += 1) {
        await page.keyboard.press('Tab');
        reached = (await focused()).text === 'View all';
    }
    check('kbd: "View all" sales is reachable by Tab', reached);
    if (SHOTS) await page.screenshot({ path: `${SHOTS}/keyboard-dashboard.jpg`, type: 'jpeg', quality: 70 });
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
