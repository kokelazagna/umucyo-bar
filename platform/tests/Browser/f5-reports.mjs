// F5 browser review (D-093/D-094) against a server on the THROWAWAY database umucyo_f1_browser_test
// (accounts from f1-seed.php). Never point it at umucyo_dev or real data. Read-only: it records nothing
// except the report_export audit rows that the two export checks write, as every export does.
//
//   node tests/Browser/f5-reports.mjs http://localhost:8001 [screenshot-dir]
//
// 1. Every report the owner may open: the page's summary, totals and row count equal the API answer
//    (digits compared, so the formatting is free to change); a preset writes its dates to the URL; the
//    print view holds every row; Excel and CSV arrive with the server's file names.
// 2. Roles: a stock manager sees the 6 stock reports and gets a 403 page on a money report; a cashier
//    has no Reports item and gets a 403 page.
// 3. Matrix: axe + overflow + console/CSP errors on the library, three reports and a print view
//    (8 widths x 2 themes).
import { chromium } from '@playwright/test';
import { AxeBuilder } from '@axe-core/playwright';
import { mkdirSync, writeFileSync } from 'node:fs';

const BASE = process.argv[2] || 'http://localhost:8001';
const SHOTS = process.argv[3] && !process.argv[3].startsWith('--') ? process.argv[3] : null;
const PASSWORD = 'Browser-Test-1'; // local test value from f1-seed.php
const WIDTHS = [320, 375, 390, 768, 1024, 1280, 1440, 1920];
const THEMES = ['light', 'dark'];
const SHOT_WIDTHS = new Set([390, 768, 1024, 1440]);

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

async function call(page, path, options = {}) {
    await budget(page, 1);
    return page.evaluate(async ([p, o]) => {
        try { return { ok: true, body: await window.ub.api(p, o) }; } catch (e) { return { ok: false, status: e.status, message: e.message }; }
    }, [path, options]);
}

const digits = (value, type) => {
    if (value === null || value === undefined || value === '' || value === 'TOTAL') return '';
    if (type === 'money') return String(Math.abs(Math.round(Number(value))));
    if (type === 'pct') return Math.abs(Number(value)).toFixed(1).replace('.', '');
    if (type === 'int') return String(Math.abs(Number(value)));
    return null; // text and dates: not compared by digits
};
const onlyDigits = (text) => String(text).replace(/\D/g, '');
const loaded = (page) => page.waitForFunction(() => {
    const summary = document.querySelector('[data-report-summary]');
    const busy = document.querySelector('[data-list-body]')?.closest('table')?.getAttribute('aria-busy') === 'true';
    return summary && summary.getAttribute('aria-busy') === 'false' && !busy;
}, null, { timeout: 15000 });

// ---------------------------------------------------------------- 1. Every report against the API (owner)
const owner = await session('f1_owner');
const page = owner.page;
const catalogue = (await call(page, 'reports')).body?.data || [];
const slugs = catalogue.flatMap((g) => g.reports.map((r) => r.slug));
check('owner: the API lists 15 reports', slugs.length === 15, slugs.join(','));

await page.goto(`${BASE}/reports`, { waitUntil: 'networkidle' });
const listed = await page.locator('[data-report-item]').count();
check('owner: the library lists 15 reports', listed === 15, listed);
await page.locator('[data-report-search]').fill('profit');
const shown = await page.locator('[data-report-item]:visible').count();
check('library search: "profit" leaves the profit reports', shown >= 3 && shown < 15, shown);

for (const slug of slugs) {
    await budget(page, 4);
    await page.goto(`${BASE}/reports/${slug}`, { waitUntil: 'networkidle' });
    await loaded(page);
    const api = (await call(page, `reports/${slug}`, { query: { per_page: 25 } })).body;
    const screen = await page.evaluate(() => ({
        figures: [...document.querySelectorAll('[data-report-summary] .ub-stat')].map((c) => [c.querySelector('[data-field="label"]').textContent, c.querySelector('[data-field="value"]').textContent]),
        totals: [...document.querySelectorAll('[data-report-totals] > *')].map((c) => c.textContent),
        totalsHidden: document.querySelector('[data-report-totals]').hidden,
        head: [...document.querySelectorAll('thead th')].map((c) => c.textContent.trim()),
        rows: document.querySelectorAll('[data-list-body] tr').length,
        pager: document.querySelector('[data-list-page]')?.textContent || '',
        period: document.querySelector('[data-period-text]').textContent,
        errors: document.querySelector('[data-list-error]')?.hidden === false,
    }));
    const summaryOk = (api.summary || []).every(([label, value, type], i) => screen.figures[i]?.[0] === label
        && (digits(value, type) === null || onlyDigits(screen.figures[i][1]) === digits(value, type)));
    check(`${slug}: summary equals the API`, summaryOk && screen.figures.length === (api.summary || []).length, JSON.stringify({ screen: screen.figures, api: api.summary }));
    const totalsOk = !api.totals ? screen.totalsHidden : api.columns.every((c, i) => {
        const expected = digits(api.totals[c.key], c.type);
        return expected === null || onlyDigits(screen.totals[i]) === expected;
    });
    check(`${slug}: totals equal the API`, totalsOk, JSON.stringify({ screen: screen.totals, api: api.totals }));
    check(`${slug}: columns and rows equal the API`, JSON.stringify(screen.head) === JSON.stringify(api.columns.map((c) => c.label))
        && screen.rows === (api.meta.total_rows ? api.rows.length : 0)
        && (api.meta.total_rows === 0 || onlyDigits(screen.pager.split('of')[1]) === String(api.meta.total_rows)), JSON.stringify({ screen, meta: api.meta }));
    check(`${slug}: no load error and no console error`, !screen.errors && !page.errors.length, page.errors.join(' | '));
}

// A preset writes its dates to the URL and the print link.
await page.goto(`${BASE}/reports/daily_sales`, { waitUntil: 'networkidle' });
await loaded(page);
await page.getByRole('button', { name: 'Last month' }).click();
// The URL changes when the request starts; the chip and the print link when the answer arrives.
await page.waitForFunction(() => document.querySelector('[data-preset="last_month"]').getAttribute('aria-pressed') === 'true', null, { timeout: 15000 });
const preset = await page.evaluate(() => ({ url: window.location.search, pressed: document.querySelector('[data-preset="last_month"]').getAttribute('aria-pressed'), print: document.querySelector('[data-report-print-link]').href }));
check('preset "Last month": dates in the URL, chip pressed, print link follows', preset.pressed === 'true' && preset.print.includes(preset.url.slice(1)), JSON.stringify(preset));

// "Top" charts: at most 10 bars, the largest API values first.
for (const [slug, field] of [['product_sales', 'revenue'], ['stock_balance', 'value']]) {
    await budget(page, 4);
    await page.goto(`${BASE}/reports/${slug}`, { waitUntil: 'networkidle' });
    await loaded(page);
    const api = (await call(page, `reports/${slug}`, { query: { per_page: 500 } })).body;
    const expected = (api.rows || []).map((r) => Number(r[field])).filter((v) => v > 0).sort((x, y) => y - x).slice(0, 10).map((v) => String(Math.round(v)));
    const bars = await page.locator('[data-report-chart] table td').allTextContents(); // the chart's hidden value table
    check(`${slug}: top chart equals the largest API values`, JSON.stringify(bars.map(onlyDigits)) === JSON.stringify(expected), JSON.stringify({ bars, expected }));
}

// Dashboard: the same period bar; "Last month" is sent as the D-085 custom range.
await budget(page, 6);
await page.goto(`${BASE}/`, { waitUntil: 'networkidle' });
await Promise.all([page.waitForResponse((r) => r.url().includes('/api/v1/dashboard?period=custom')), page.locator('[data-dash-periods] [data-period="last_month"]').click()]);
await page.waitForFunction(() => document.querySelector('[data-period="last_month"]').getAttribute('aria-pressed') === 'true', null, { timeout: 15000 });
const dash = await page.evaluate(() => ({ url: window.location.search, from: document.querySelector('#dash-from').value, to: document.querySelector('#dash-to').value, flow: document.querySelectorAll('[data-dash-flow] .ub-chart__bar').length }));
check('dashboard: "Last month" fills the dates, the URL and the money chart', /period=custom&from=\d{4}-\d{2}-01&to=/.test(dash.url) && dash.from.endsWith('-01') && dash.flow === 4, JSON.stringify(dash));

// Print view: every row of the period.
const month = (await call(page, 'reports/daily_sales', { query: { from: '2026-12-01', to: '2026-12-31', per_page: 1 } })).body;
await page.goto(`${BASE}/reports/daily_sales/print?from=2026-12-01&to=2026-12-31`, { waitUntil: 'networkidle' });
await page.waitForFunction(() => !document.querySelector('[data-print-now]').disabled || !document.querySelector('[data-print-too-many]').hidden, null, { timeout: 30000 });
const printed = await page.evaluate(() => document.querySelectorAll('[data-print-rows-body] tr').length);
check('print view: every row of the period', printed === month.meta.total_rows, `${printed} of ${month.meta.total_rows}`);
if (SHOTS) await page.screenshot({ path: `${SHOTS}/print-daily-sales.jpg`, type: 'jpeg', quality: 72, fullPage: true });

// Downloads with the session (the server writes a report_export audit row each).
for (const format of ['xlsx', 'csv']) {
    await budget(page, 1);
    const file = await page.evaluate(async (f) => {
        const r = await fetch(`/api/v1/reports/daily_sales/export?format=${f}&from=2026-12-01&to=2026-12-31`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        return { status: r.status, name: r.headers.get('Content-Disposition'), size: (await r.blob()).size };
    }, format);
    check(`export ${format}: file with the server's name`, file.status === 200 && file.name.includes(`bssbms_daily_sales_2026-12-01_2026-12-31.${format}`) && file.size > 0, JSON.stringify(file));
}

// ---------------------------------------------------------------- 2. Roles
const stock = await session('f1_stock');
await stock.page.goto(`${BASE}/reports`, { waitUntil: 'networkidle' });
const stockCount = await stock.page.locator('[data-report-item]').count();
check('stock manager: 6 stock reports in the library', stockCount === 6, stockCount);
const refused = await stock.page.goto(`${BASE}/reports/daily_sales`);
check('stock manager: a money report is a 403 page', refused.status() === 403);
await stock.context.close();

const cashier = await session('f1_cashier');
const cashierNav = await cashier.page.locator('.ub-sidebar').getByText('Reports', { exact: true }).count();
check('cashier: no Reports item in the sidebar', cashierNav === 0, cashierNav);
const cashierRefused = await cashier.page.goto(`${BASE}/reports`);
check('cashier: the library is a 403 page', cashierRefused.status() === 403);
await cashier.context.close();

// ---------------------------------------------------------------- 3. Matrix (owner, theme explicit)
const state = await owner.context.storageState();
const pagePaths = {
    library: '/reports',
    dashboard: '/?period=this_month',
    'product-sales': '/reports/product_sales?from=2026-12-01&to=2026-12-31',
    'daily-sales': '/reports/daily_sales?from=2026-12-01&to=2026-12-31',
    'stock-balance': '/reports/stock_balance',
    'net-profit': '/reports/net_profit',
    'print-weekly': '/reports/weekly_sales/print',
};
const matrix = [];
const OVERFLOW_OK = '.ub-table-wrap, .ub-chips, .ub-invoice__scroll, .ub-visually-hidden, dialog:not([open]), .ub-sidebar, [hidden]';
for (const [name, path] of Object.entries(pagePaths)) {
    for (const theme of THEMES) {
        for (const width of WIDTHS) {
            const { context, page: p } = await session(null, { viewport: { width, height: 1000 }, colorScheme: theme, storageState: state }, 'f1_owner');
            await budget(p, 6);
            const response = await p.goto(BASE + path, { waitUntil: 'networkidle' });
            const actual = await p.evaluate(() => document.documentElement.dataset.theme);
            const overflow = await p.evaluate((ok) => {
                const w = document.documentElement.clientWidth;
                const offenders = [...document.querySelectorAll('body *')].filter((el) => {
                    const r = el.getBoundingClientRect();
                    if (r.width === 0 || r.right <= w + 1) return false;
                    return !el.closest(ok);
                }).slice(0, 5).map((el) => `${el.tagName.toLowerCase()}.${[...el.classList].join('.')}`);
                return { scrollWidth: document.documentElement.scrollWidth, width: w, offenders };
            }, OVERFLOW_OK);
            const axe = await new AxeBuilder({ page: p }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
            const serious = axe.violations.filter((v) => ['serious', 'critical'].includes(v.impact));
            // The print view is always light (x-layouts.print fixedTheme).
            const themeOk = name.startsWith('print') ? actual === 'light' : actual === theme;
            const ok = response.status() === 200 && themeOk && overflow.scrollWidth <= overflow.width
                && !overflow.offenders.length && !serious.length && !p.errors.length;
            matrix.push({ name, theme, width, ok, status: response.status(), actual, scroll: overflow.scrollWidth, offenders: overflow.offenders,
                axe: axe.violations.map((v) => `${v.impact}: ${v.id} (${v.nodes.length}) ${v.nodes[0]?.target?.[0] ?? ''}`), errors: p.errors });
            if (SHOTS && SHOT_WIDTHS.has(width)) await p.screenshot({ path: `${SHOTS}/${name}-${width}-${theme}.jpg`, type: 'jpeg', quality: 72, fullPage: true });
            await context.close();
        }
    }
}

await browser.close();

for (const c of checks) console.log(`${c.ok ? 'PASS' : 'FAIL'} ${c.name}${c.detail && !c.ok ? ` -- ${c.detail.slice(0, 400)}` : ''}`);
for (const r of matrix) {
    console.log(`${r.ok ? 'PASS' : 'FAIL'} ${r.name.padEnd(14)} ${r.theme.padEnd(5)} ${String(r.width).padStart(4)}px status=${r.status} scroll=${r.scroll} axe=[${r.axe.join('; ')}]`
        + (r.offenders.length ? ` overflow=${r.offenders.join(',')}` : '') + (r.errors.length ? ` errors=${r.errors.length}: ${r.errors[0].slice(0, 160)}` : ''));
}
if (SHOTS) writeFileSync(`${SHOTS}/results.json`, JSON.stringify({ checks, matrix }, null, 2));
const passed = checks.filter((c) => c.ok).length;
const mPassed = matrix.filter((r) => r.ok).length;
console.log(`checks: ${passed}/${checks.length} passed; matrix: ${mPassed}/${matrix.length} passed`);
process.exit(passed === checks.length && mPassed === matrix.length ? 0 : 1);
