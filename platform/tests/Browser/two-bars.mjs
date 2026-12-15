// D-126: two bars register themselves and set up the same area, table, category and barcode. THROWAWAY database only.
//   node tests/Browser/two-bars.mjs http://localhost:8001 [screenshot folder]
import { signUpCode } from './sign-up-code.mjs';
import { chromium } from '@playwright/test';

const BASE = process.argv[2] || 'http://localhost:8001';
const SHOTS = process.argv[3];
const t = Date.now().toString(36);
let failed = 0;
const check = (name, ok, detail = '') => { console.log(`${ok ? 'PASS' : 'FAIL'}  ${name}${ok ? '' : `  ${detail}`}`); if (!ok) failed += 1; };
const browser = await chromium.launch();

async function bar(n) {
    const page = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
    await page.goto(`${BASE}/register`, { waitUntil: 'networkidle' });
    for (const [field, value] of Object.entries({ bar_name: `Twin Bar ${n} ${t}`, full_name: `Owner ${n}`, phone: '0788000000', email: `twin${n}-${t}@example.test`, password: 'Browser-Test-1' })) await page.fill(`[name="${field}"]`, value);
    await page.check('#accept-terms');
    await page.click('button[type="submit"]');
    await page.waitForURL('**/register/confirm');
    await page.fill('[name="code"]', signUpCode(`twin${n}-${t}@example.test`));
    await page.click('button[type="submit"]');
    await page.waitForURL(`${BASE}/`, { timeout: 20000 });
    const post = (path, body) => page.evaluate(async ([p, b]) => {
        const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)[1]);
        const r = await fetch(`/api/v1/${p}`, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token }, body: JSON.stringify(b) });
        return { status: r.status, json: await r.json() };
    }, [path, body]);
    const area = await post('areas', { name: `Terrace ${t}`, sort_order: 1 });
    const table = await post('tables', { code: `T1-${t}`, area_id: area.json.data?.id, capacity: 4 });
    const category = await post('categories', { name: `Beer ${t}` });
    const product = await post('products', { name: `Lager of bar ${n} ${t}`, category_id: category.json.data?.id, barcode: `BC${t}`, base_unit: 'bottle', purchase_price: '800', selling_price: '1200', min_stock: '10', status: 'active', units: [{ name: 'crate', factor: '24', price: '27000' }] });
    const again = await post('tables', { code: `T1-${t}`, area_id: (await post('areas', { name: `Lounge ${t}`, sort_order: 2 })).json.data?.id, capacity: 4 });
    for (const [what, r] of Object.entries({ area, table, category, product })) check(`bar ${n}: ${what} accepted`, r.status === 201, JSON.stringify(r));
    check(`bar ${n}: the same table code twice is refused`, again.status === 422, JSON.stringify(again));
    return page;
}
const pages = [await bar(1), await bar(2)];
for (const [i, page] of pages.entries()) {
    await page.goto(`${BASE}/tables`, { waitUntil: 'networkidle' });
    await page.locator('.ub-table-tile').first().waitFor();
    check(`bar ${i + 1}: floor shows one T1`, await page.locator(`text="T1-${t.toUpperCase()}"`).count() === 1, String(await page.locator(`text="T1-${t.toUpperCase()}"`).count()));
    if (SHOTS) await page.screenshot({ path: `${SHOTS}/twin-${i + 1}.png` });
    await page.goto(`${BASE}/products`, { waitUntil: 'networkidle' });
    await page.locator('main').getByText('Lager of bar').first().waitFor();
    const text = await page.textContent('main');
    check(`bar ${i + 1}: sees only its own product`, text.includes(`Lager of bar ${i + 1}`) && !text.includes(`Lager of bar ${2 - i}`));
}
await browser.close();
console.log(failed ? `${failed} failed` : 'All passed');
process.exit(failed ? 1 : 0);
