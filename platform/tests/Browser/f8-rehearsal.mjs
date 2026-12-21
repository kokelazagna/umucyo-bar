// F8 plan §3, steps 7 to 10: the switch day on an EMPTY rehearsal database (umucyo_f8_rehearsal_test), built as
// docs/operations/SERVER_SETUP_GUIDE.md §5 says and served by a production copy of the app. The connection goes
// through a proxy, so it can really be cut. Every figure is worked out by hand below and compared.
// Each run makes its own two bars, so nothing has to be deleted between runs.
//   PASS_ADMIN=… PASS_STAFF=… node tests/Browser/f8-rehearsal.mjs [server-port=8003] [screenshot-dir]
import { chromium } from '@playwright/test';
import http from 'node:http';

const TARGET = Number(process.argv[2] || 8003);
const SHOTS = process.argv[3];
const BASE = 'http://localhost:8013';
const { PASS_ADMIN, PASS_STAFF } = process.env;
const TAG = Date.now().toString(36);
let up = true;
await new Promise((r) => {
    http.createServer((req, res) => {
        if (!up) { req.socket.destroy(); return; }
        const f = http.request({ host: '127.0.0.1', port: TARGET, method: req.method, path: req.url, headers: req.headers }, (a) => { res.writeHead(a.statusCode, a.headers); a.pipe(res); });
        f.on('error', () => req.socket.destroy());
        req.pipe(f);
    }).listen(8013, r);
});
const checks = [];
const check = (name, ok, detail = '') => { checks.push(!!ok); console.log(`${ok ? 'PASS' : 'FAIL'}  ${name}${ok ? '' : `  → ${typeof detail === 'string' ? detail : JSON.stringify(detail)}`}`); };
const same = (name, got, want) => check(`${name}: ${want}`, String(Number(got)) === String(want), `got ${got}`);
const sleep = (ms) => new Promise((r) => { setTimeout(r, ms); });
const until = async (test, ms = 40000) => { for (const end = Date.now() + ms; Date.now() < end; await sleep(300)) { if (await test()) return true; } return false; };
const browser = await chromium.launch();
const errors = [];
async function device(login, password, path = '/login') {
    const page = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
    page.on('pageerror', (e) => errors.push(`${login}: ${e}`));
    page.on('console', (m) => { if (m.type() === 'error' && !/Failed to load resource|net::ERR_/.test(m.text())) errors.push(`${login}: ${m.text()}`); });
    await page.goto(BASE + path);
    await page.fill('[name="login"]', login);
    await page.fill('[name="password"]', password);
    await Promise.all([page.waitForURL((u) => !u.pathname.endsWith('/login')), page.getByRole('button', { name: 'Sign in' }).click()]);
    await page.waitForLoadState('networkidle');
    return page;
}
const raw = (page, method, path, body) => page.evaluate(async ([m, p, b]) => {
    try { return { ok: true, body: await window.ub.api(p, { method: m, body: b }) }; } catch (e) { return { ok: false, status: e.status, message: e.message, errors: e.errors }; }
}, [method, path, body]);
async function api(page, method, path, body) {
    const r = await raw(page, method, path, body);
    if (!r.ok) throw new Error(`${method} ${path}: ${JSON.stringify(r)}`);
    return r.body?.data ?? r.body;
}
const key = () => `f8-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Africa/Kigali' }).format(new Date());
const shot = (page, name) => (SHOTS ? page.screenshot({ path: `${SHOTS}/${name}.png` }) : null);
const queued = (page) => page.evaluate(() => new Promise((resolve) => {
    const open = indexedDB.open('umucyo_offline');
    open.onsuccess = () => { const r = open.result.transaction('queue').objectStore('queue').getAll(); r.onsuccess = () => { open.result.close(); resolve(r.result.length); }; };
}));
const ready = (page, path) => until(() => page.evaluate(async (p) => !!navigator.serviceWorker.controller && !!(await (await caches.open('ub-pages')).match(p, { ignoreVary: true })), path));
const tap = async (page, name) => { // a product with a crate asks for the unit: the bottle comes first
    await page.locator('[data-pos-tiles] .ub-product-tile', { hasText: name }).click({ timeout: 30000 });
    await page.locator('dialog[open] button', { hasText: 'RWF' }).first().click();
};

// ------------------------------------------------ step 7: the console, the plan, the bar
const admin = await device('rehearsal_admin', PASS_ADMIN, '/platform/login');
check('the platform administrator signs in', admin.url().includes('/platform'));
const plan = await api(admin, 'POST', 'platform/plans', { code: `rehearsal-${TAG}`, name: 'Rehearsal plan', max_users: 10, max_locations: 1 });
const bars = [];
for (const n of [1, 2]) {
    bars.push(await api(admin, 'POST', 'platform/organizations', { name: `Rehearsal Bar ${n} ${TAG}`, slug: `rehearsal-bar-${n}-${TAG}`, owner_full_name: `Owner ${n}`, owner_username: `owner${n}_${TAG}`, owner_password: PASS_STAFF, owner_password_confirmation: PASS_STAFF }));
}
await api(admin, 'PUT', `platform/organizations/${bars[0].id}/subscription`, { plan_id: plan.id, status: 'active' });
await admin.goto(`${BASE}/platform/organizations`, { waitUntil: 'networkidle' });
check('the console lists the bar', await admin.getByText(`Rehearsal Bar 1 ${TAG}`).first().isVisible());

const owner = await device(`owner1_${TAG}`, PASS_STAFF);
await api(owner, 'PUT', 'organization', { name: `Rehearsal Bar 1 ${TAG}`, tin: '100200300', phone: '+250 788 000 000', address: 'KG 7 Ave, Kigali', receipt_note: 'Murakoze!' });
const roles = await api(owner, 'GET', 'roles');
check('the five roles exist', ['owner', 'manager', 'cashier', 'stock_manager', 'waiter'].every((r) => roles.some((x) => x.name === r)), roles);
const staff = {};
for (const role of ['manager', 'cashier', 'stock_manager', 'waiter']) {
    staff[role] = await api(owner, 'POST', 'users', { full_name: `Test ${role}`, username: `${role}_${TAG}`, role_id: roles.find((r) => r.name === role).id, status: 'active', password: PASS_STAFF, password_confirmation: PASS_STAFF });
}
const area = await api(owner, 'POST', 'areas', { name: 'Terrace', sort_order: 1 });
const tables = [];
for (const code of ['T1', 'T2']) tables.push(await api(owner, 'POST', 'tables', { code, area_id: area.id, capacity: 4 }));
await api(owner, 'POST', 'waiter-assignments', { user_id: staff.waiter.id, table_id: tables[0].id });

// ------------------------------------------------ step 8: products and opening stock
const category = await api(owner, 'POST', 'categories', { name: 'Drinks' });
const make = (name, buy, sell, crate) => api(owner, 'POST', 'products', { name, category_id: category.id, base_unit: 'bottle', purchase_price: buy, selling_price: sell, min_stock: 5, status: 'active', units: [{ name: 'crate', factor: 24, price: crate }] });
await make('Primus 72cl', '800', '1000', '23000');
await make('Fanta 30cl', '400', '600', '14000');
const customer = await api(owner, 'POST', 'customers', { full_name: 'Test Customer', phone: '0788111222', credit_limit: '20000' });

// ------------------------------------------------ step 9: each role sees only its menu
const people = { owner };
for (const role of Object.keys(staff)) people[role] = await device(`${role}_${TAG}`, PASS_STAFF);
const { manager, cashier, stock_manager: stockman } = people;
const menus = {
    manager: [['Reports', 'Purchases', 'Point of sale'], ['Users', 'Data export']],
    cashier: [['Point of sale', 'Cash sessions'], ['Users', 'Purchases', 'Organization']],
    stock_manager: [['Inventory', 'Purchases'], ['Point of sale', 'Cash sessions', 'Users']],
    waiter: [['Take an order', 'My orders'], ['Point of sale', 'Sales', 'Cash sessions', 'Reports', 'Users']],
};
for (const [role, [sees, not]] of Object.entries(menus)) {
    const links = (await people[role].locator('nav a').allInnerTexts()).map((t) => t.trim());
    check(`${role}: the right menu`, sees.every((l) => links.includes(l)) && !not.some((l) => links.includes(l)), links.join(', '));
}
for (const [role, path] of [['cashier', 'users'], ['waiter', 'sales'], ['waiter', 'cash/sessions'], ['stock_manager', 'sales'], ['manager', 'users']]) {
    check(`${role} is refused ${path} by the server`, (await raw(people[role], 'GET', path)).status === 403);
}

const catalogue = await api(stockman, 'GET', 'products');
const product = (n) => catalogue.find((p) => p.name.startsWith(n));
const primus = await api(stockman, 'GET', `products/${product('Primus').id}`);
const fanta = await api(stockman, 'GET', `products/${product('Fanta').id}`);
const unit = (p, factor) => p.units.find((u) => (u.factor ?? u.conversion_factor) === factor).id;
// Opening stock is a purchase paid by bank, never an adjustment: an adjustment on a new product has cost 0 (F8 finding).
const opening = await api(stockman, 'POST', 'purchases', { supplier_id: '__other__', supplier_other: 'Opening stock', purchase_date: today, amount_paid: '57600', payment_method: 'bank',
    items: [{ product_id: primus.id, unit_id: unit(primus, 1), quantity: 48, unit_cost: '800' }, { product_id: fanta.id, unit_id: unit(fanta, 1), quantity: 48, unit_cost: '400' }] });
await api(stockman, 'POST', `purchases/${opening.id}/confirm`);
const purchase = await api(stockman, 'POST', 'purchases', { supplier_id: '__other__', supplier_other: 'Test Supplier', purchase_date: today, amount_paid: '0', items: [{ product_id: primus.id, unit_id: unit(primus, 24), quantity: 2, unit_cost: '19200' }] });
await api(stockman, 'POST', `purchases/${purchase.id}/confirm`);
const paid = await raw(manager, 'POST', `purchases/${purchase.id}/pay`, { amount: '38400', payment_method: 'mobile_money' });
check('the manager pays the purchase by mobile money', paid.ok, paid);
const stockOf = async (p) => (await api(stockman, 'GET', `products/${p.id}`)).quantity_in_stock;
same('Primus after opening stock and purchase', await stockOf(primus), 96);
same('its average cost', (await api(stockman, 'GET', `products/${primus.id}`)).avg_cost, 800);

// ------------------------------------------------ step 10: the day at the till
const session = await api(cashier, 'POST', 'cash/sessions', { opening_balance: '50000' });
await cashier.goto(`${BASE}/pos`);
await tap(cashier, 'Fanta');
await cashier.locator('[data-pos-charge]').click();
check('a cash sale at the counter', await until(async () => (await api(owner, 'GET', 'sales')).length === 1));
await api(cashier, 'POST', 'sales', { client_id: key(), items: [{ product_id: primus.id, unit_id: unit(primus, 1), quantity: 5 }], payments: [{ method: 'cash', amount: '2000' }], customer_id: String(customer.id) });
const wrong = await api(cashier, 'POST', 'sales', { client_id: key(), items: [{ product_id: primus.id, unit_id: unit(primus, 1), quantity: 1 }], payments: [{ method: 'cash', amount: '1000' }] });
const cancelled = await raw(manager, 'POST', `sales/${wrong.id}/cancel`, { reason: 'Rehearsal: wrong sale' });
check('the manager cancels a wrong sale', cancelled.ok, cancelled);

// A device keeps the products for 15 minutes: staff devices sign in AFTER the stock is entered (F8 finding).
const waiter = await device(`waiter_${TAG}`, PASS_STAFF);
// the connection is cut: two counter sales and a waiter's order
check('the till and the waiter’s page are ready offline', await ready(cashier, '/pos') && await ready(waiter, '/tables/order'));
await sleep(1500);
up = false;
await cashier.goto(`${BASE}/pos`);
for (const method of ['cash', 'mobile_money']) {
    await tap(cashier, 'Fanta');
    await cashier.locator('[data-pos-pay-method]').first().selectOption(method);
    await cashier.locator('[data-pos-charge]').click();
    await cashier.locator('#pos-kept').waitFor({ state: 'visible' });
    await cashier.locator('#pos-kept').getByRole('button', { name: 'New sale' }).click();
}
await shot(cashier, 'f8-till-offline');
await waiter.goto(`${BASE}/tables/order`);
await tap(waiter, 'Primus');
for (let i = 0; i < 3; i += 1) await waiter.locator('[data-order-lines] [data-order-step="1"]').click();
await waiter.waitForFunction(() => document.querySelector('[data-order-table]').value);
await waiter.locator('[data-order-send]').click();
check('without internet: 2 sales and 1 order wait on their devices', await until(async () => (await queued(cashier)) === 2 && (await queued(waiter)) === 1, 15000), [await queued(cashier), await queued(waiter)]);
up = true;
check('all sent by themselves when the internet is back', await until(async () => (await queued(cashier)) + (await queued(waiter)) === 0, 60000));

const t1 = (await api(cashier, 'GET', 'tables')).find((t) => t.code === 'T1');
same('the bill of table T1', t1.sale_total, 4000);
await api(cashier, 'POST', `table-sessions/${t1.session_id}/settle`, { client_id: key(), payments: [{ method: 'cash', amount: '4000' }] });
await api(cashier, 'POST', `customers/${customer.id}/payments`, { amount: '1000', payment_method: 'cash' });
check('a cashier may not record an expense', (await raw(cashier, 'GET', 'expenses')).status === 403);
const expense = await raw(manager, 'POST', 'expenses', { category_id: '__other__', category_other: 'Transport', description: 'Rehearsal', amount: '1500', payment_method: 'cash', expense_date: today });
check('the manager records an expense paid from the till', expense.ok, expense);

// Cash: 50,000 + 600 + 2,000 + 600 + 4,000 + 1,000 − 1,500 = 56,700 (the cancelled 1,000 went in and out).
const closed = await raw(cashier, 'POST', `cash/sessions/${session.id}/close`, { counted: '56700', notes: 'Rehearsal' });
check('the cash session closes', closed.ok, closed);
same('expected cash', closed.body?.expected ?? closed.body?.data?.expected_cash, 56700);
same('difference', closed.body?.variance ?? closed.body?.data?.variance, 0);

// ------------------------------------------------ the owner reads the day
same('Fanta left', await stockOf(fanta), 45); // 48 − 3
same('Primus left', await stockOf(primus), 87); // 96 − 5 − 4
const profit = (await api(owner, 'GET', 'reports/net_profit'));
const line = (text) => (profit.rows ?? []).find((r) => r.line.startsWith(text))?.amount;
same('revenue', line('Sales revenue'), 10800); // 3 × 600 + 9 × 1,000
same('cost of goods', line('Less: cost'), 8400); // 3 × 400 + 9 × 800
same('net profit', line('NET PROFIT'), 900); // 2,400 − 1,500
const figures = await api(owner, 'GET', 'dashboard');
same('sales on the owner’s home', figures.today.sales, 10800);
same('stock value', figures.stock.value, 87600); // 45 × 400 + 87 × 800
const debt = await api(owner, 'GET', `customers/${customer.id}`);
same('the customer owes', debt.current_debt, 2000);
await owner.goto(`${BASE}/`, { waitUntil: 'networkidle' });
await shot(owner, 'f8-owner-home');
const sale = (await api(owner, 'GET', 'sales'))[0].id;
await owner.goto(`${BASE}/sales/${sale}/receipt`, { waitUntil: 'networkidle' });
check('the receipt shows the bar’s own details', /TIN 100200300[\s\S]*Murakoze!/.test(await owner.locator('main').innerText()));

// ------------------------------------------------ the other bar sees nothing
const other = await device(`owner2_${TAG}`, PASS_STAFF);
for (const path of ['products', 'sales', 'customers', 'cash/sessions', 'purchases']) check(`the other bar sees no ${path}`, (await api(other, 'GET', path)).length === 0);
check('the other bar cannot open a sale of this bar', (await raw(other, 'GET', `sales/${sale}`)).status === 404);
check('no error on any page', errors.length === 0, errors.slice(0, 3).join(' | '));
await browser.close();
console.log(`${checks.filter(Boolean).length}/${checks.length} passed`);
process.exit(checks.every(Boolean) ? 0 : 1);
