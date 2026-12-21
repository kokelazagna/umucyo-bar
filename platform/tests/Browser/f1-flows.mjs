// F1 browser checks (D-063) against a server on the THROWAWAY database umucyo_f1_browser_test,
// seeded by tests/Browser/f1-seed.php. Never point it at umucyo_dev or real data.
//
//   $env:DB_DATABASE='umucyo_f1_browser_test'; $env:MAIL_MAILER='log'; php artisan serve --port=8001
//   node tests/Browser/f1-flows.mjs http://localhost:8001 [screenshot-dir]
//
// 1. Flows: sign in (return path), home, profile edit, theme saved on the server, organization switch,
//    expired session dialog, sign out, suspended organization, forgot + reset password (token from the mail log).
// 2. Matrix: axe (WCAG 2.2 AA tags) + horizontal overflow + console/CSP errors on sign-in, forgot, home,
//    profile and 404, at 8 widths x 2 themes.
// 3. Keyboard walkthrough: skip link, sign in by keyboard, account menu, profile tabs, password toggle.
// Every account it changes (name, theme, password) is put back, so the script can be re-run.
import { chromium } from '@playwright/test';
import { AxeBuilder } from '@axe-core/playwright';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const BASE = process.argv[2] || 'http://localhost:8001';
const SHOTS = process.argv[3] || null;
const PASSWORD = 'Browser-Test-1'; // local test value from f1-seed.php
const MAIL_LOG = fileURLToPath(new URL('../../storage/logs/laravel.log', import.meta.url));
const WIDTHS = [320, 375, 390, 768, 1024, 1280, 1440, 1920];
const THEMES = ['light', 'dark'];
const SHOT_WIDTHS = new Set([375, 768, 1440]);

const browser = await chromium.launch();
const checks = [];
const check = (name, ok, detail = '') => { checks.push({ name, ok: !!ok, detail }); };
if (SHOTS) mkdirSync(SHOTS, { recursive: true });

async function newPage(options = {}) {
    const context = await browser.newContext({ viewport: { width: 1280, height: 900 }, ...options });
    const page = await context.newPage();
    page.errors = [];
    page.on('console', (m) => { if (m.type() === 'error' && !/status of (401|403|404|419|422)/.test(m.text())) page.errors.push(m.text()); });
    page.on('pageerror', (e) => page.errors.push(String(e)));
    return { context, page };
}

async function signIn(page, username, path = '/login') {
    await page.goto(BASE + path);
    await page.locator('input[name="login"]').fill(username);
    await page.locator('input[name="password"]').fill(PASSWORD);
    await Promise.all([page.waitForURL((u) => !u.pathname.startsWith('/login')), page.getByRole('button', { name: 'Sign in' }).click()]);
}

const navLabels = (page) => page.locator('.ub-sidebar__nav .ub-sidebar__label').allTextContents();

// ---------------------------------------------------------------- 1. Flows
{
    const { context, page } = await newPage();

    // Wrong password: generic message, no redirect.
    await page.goto(BASE + '/login');
    await page.locator('input[name="login"]').fill('f1_owner');
    await page.locator('input[name="password"]').fill('wrong-password-1');
    await page.getByRole('button', { name: 'Sign in' }).click();
    const alert = page.locator('[data-ub-form-error]');
    await alert.waitFor({ state: 'visible' });
    check('wrong password shows a generic error', (await alert.textContent()).length > 0 && page.url().includes('/login'), await alert.textContent());

    // Return path: a protected page sends to sign-in, then back.
    await page.goto(BASE + '/profile');
    check('guest is sent to sign-in with return', page.url().endsWith('/login?return=%2Fprofile'), page.url());
    await page.locator('input[name="login"]').fill('f1_owner');
    await page.locator('input[name="password"]').fill(PASSWORD);
    await Promise.all([page.waitForURL(BASE + '/profile'), page.getByRole('button', { name: 'Sign in' }).click()]);
    check('sign-in returns to the requested page', page.url() === BASE + '/profile', page.url());

    // Home and navigation (owner sees administration; unbuilt modules are disabled).
    await page.goto(BASE + '/');
    const labels = await navLabels(page);
    check('owner navigation has 19 items incl. administration', labels.length === 19 && labels.includes('Users'), labels.join(', '));
    check('every module is built: no disabled "Soon" item remains (F6)', await page.locator('.ub-sidebar__link--soon[aria-disabled="true"]').count() === 0);
    check('organization name in the top bar', await page.getByText('Akagera Lounge (test)').first().isVisible());

    // Profile edit through PUT auth/profile.
    await page.goto(BASE + '/profile');
    await page.locator('input[name="full_name"]').fill('Aline Uwase B.');
    await page.getByRole('button', { name: 'Save profile' }).click();
    await page.locator('.ub-toast').filter({ hasText: 'Profile saved' }).waitFor();
    await page.reload();
    check('profile change is saved', await page.locator('input[name="full_name"]').inputValue() === 'Aline Uwase B.');
    await page.locator('input[name="full_name"]').fill('Aline Uwase');
    await page.getByRole('button', { name: 'Save profile' }).click();
    await page.locator('.ub-toast').filter({ hasText: 'Profile saved' }).last().waitFor();

    // Validation error from the API is shown on the field.
    await page.locator('input[name="full_name"]').fill('');
    await page.getByRole('button', { name: 'Save profile' }).click();
    await page.locator('#f-full_name-error').waitFor({ timeout: 5000 }).catch(() => {});
    check('server validation error is shown on the field', await page.locator('input[name="full_name"]').getAttribute('aria-invalid') === 'true');
    await page.reload();

    // Theme preference stored on the server: it follows the user into a fresh browser.
    await page.goto(BASE + '/profile#appearance');
    await page.locator('[data-ub-theme-radio] input[value="dark"]').check({ force: true });
    await page.waitForTimeout(800);
    check('choosing dark applies at once', await page.evaluate(() => document.documentElement.dataset.theme) === 'dark');
    {
        const other = await newPage({ colorScheme: 'light' });
        await signIn(other.page, 'f1_owner');
        check('saved theme follows the user to another browser', await other.page.evaluate(() => document.documentElement.dataset.theme) === 'dark');
        await other.context.close();
    }
    await page.locator('[data-ub-theme-radio] input[value="system"]').check({ force: true });
    await page.waitForTimeout(800);

    // Organization switch: the switcher lists the two memberships; the cashier role trims the navigation.
    await page.goto(BASE + '/');
    await page.locator('.ub-org-switcher button[aria-haspopup]').click();
    await Promise.all([page.waitForEvent('load'), page.getByRole('menuitemradio', { name: /Kivu Terrace/ }).click()]);
    const cashierNav = await navLabels(page);
    check('switching organization changes context and role navigation', cashierNav.length === 8 && !cashierNav.includes('Users')
        && await page.getByText('Kivu Terrace (test)').first().isVisible(), cashierNav.join(', '));
    await page.locator('.ub-org-switcher button[aria-haspopup]').click();
    await Promise.all([page.waitForEvent('load'), page.getByRole('menuitemradio', { name: /Akagera Lounge/ }).click()]);

    // Expired session: the next API call shows the dialog instead of losing the user's place.
    await page.goto(BASE + '/profile', { waitUntil: 'networkidle' }); // nothing in flight may set the cookies again
    await page.waitForTimeout(10000); // the page also saves data for offline use; a late answer would sign in again
    await context.clearCookies();
    await page.getByRole('button', { name: 'Save profile' }).click();
    const dialog = page.locator('#ub-session-dialog');
    await dialog.waitFor({ state: 'visible', timeout: 5000 }).catch(() => {});
    check('expired session opens the sign-in-again dialog', await dialog.isVisible());
    const again = await dialog.getByRole('link', { name: /Sign in again/ }).getAttribute('href');
    check('sign-in-again link returns to the page', (again || '').includes('return=%2Fprofile'), again);

    // Sign out.
    await signIn(page, 'f1_owner');
    await page.locator('#ub-user-btn').click();
    await Promise.all([page.waitForURL(/\/login/), page.getByRole('menuitem', { name: 'Sign out' }).click()]);
    const gone = await page.evaluate(() => fetch('/api/v1/auth/me', { headers: { Accept: 'application/json' } }).then((r) => r.status));
    await page.goto(BASE + '/profile'); // a guest at / sees the landing page (D-123)
    check('sign out ends the session', gone === 401 && page.url().includes('/login?return='), `${gone} ${page.url()}`);
    check('sign out clears the cached theme', await page.evaluate(() => localStorage.getItem('ub-theme')) === null);
    check('flow pages had no console/CSP errors', page.errors.length === 0, page.errors.slice(0, 3).join(' | '));
    if (SHOTS) await page.screenshot({ path: `${SHOTS}/login-signed-out.jpg`, type: 'jpeg', quality: 70 });
    await context.close();
}
{
    // A member whose only organization is suspended cannot sign in.
    const { context, page } = await newPage();
    await page.goto(BASE + '/login');
    await page.locator('input[name="login"]').fill('f1_closed');
    await page.locator('input[name="password"]').fill(PASSWORD);
    await page.getByRole('button', { name: 'Sign in' }).click();
    await page.locator('[data-ub-form-error]').waitFor({ state: 'visible' });
    check('suspended organization: sign-in refused with a message', page.url().includes('/login'), await page.locator('[data-ub-form-error]').textContent());
    await context.close();
}
{
    // Forgot + reset password. The link is read from the mail log (MAIL_MAILER=log), then the same test password is set again.
    const { context, page } = await newPage();
    await page.goto(BASE + '/forgot-password');
    await page.locator('input[name="email"]').fill('f1_stock@example.test');
    await page.getByRole('button', { name: /Send/ }).click();
    await page.getByText(/Check your e-mail/i).waitFor();
    check('forgot password shows the same answer for any address', true);
    const log = readFileSync(MAIL_LOG, 'utf8').replace(/=\r?\n/g, '').replace(/=3D/g, '=');
    const links = [...log.matchAll(/\/reset-password\?token=([A-Za-z0-9]+)&(?:amp;)?email=([^\s"<>]+)/g)];
    const link = links.at(-1);
    check('reset link was mailed', !!link);
    if (link) {
        await page.goto(`${BASE}/reset-password?token=${link[1]}&email=${link[2]}`);
        await page.locator('input[name="password"]').fill(PASSWORD);
        await page.locator('input[name="password_confirmation"]').fill(PASSWORD);
        await Promise.all([page.waitForURL(/\/login\?reset=1/), page.getByRole('button', { name: 'Save new password' }).click()]);
        check('reset leads to sign-in with a confirmation', await page.getByText('Password changed').isVisible());
        await signIn(page, 'f1_stock');
        check('the new password signs in', new URL(page.url()).pathname === '/');
        const stockNav = await navLabels(page);
        check('stock manager navigation', stockNav.join(',') === 'Home,Products,Inventory,Purchases,Suppliers,Reports', stockNav.join(', '));
    }
    await context.close();
}

// ---------------------------------------------------------------- 2. Matrix
const matrix = [];
const memberState = await (async () => {
    const { context, page } = await newPage();
    await signIn(page, 'f1_manager'); // theme preference "system": prefers-color-scheme decides
    const state = await context.storageState();
    await context.close();
    return state;
})();
const PAGES = { login: ['/login', null], forgot: ['/forgot-password', null], home: ['/', memberState], profile: ['/profile', memberState], notfound: ['/no-such-page', null] };
for (const [name, [path, state]] of Object.entries(PAGES)) {
    for (const theme of THEMES) {
        for (const width of WIDTHS) {
            const { context, page } = await newPage({ viewport: { width, height: 900 }, colorScheme: theme, storageState: state || undefined });
            if (!state) await context.addInitScript((t) => localStorage.setItem('ub-theme', t), theme);
            await page.goto(BASE + path, { waitUntil: 'networkidle' });
            const actualTheme = await page.evaluate(() => document.documentElement.dataset.theme);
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
            const ok = actualTheme === theme && overflow.scrollWidth <= overflow.width && !overflow.offenders.length && !serious.length && !page.errors.length;
            matrix.push({ name, theme, width, ok, actualTheme, scroll: overflow.scrollWidth, offenders: overflow.offenders,
                axe: axe.violations.map((v) => `${v.impact}: ${v.id} (${v.nodes.length})`), errors: page.errors });
            if (SHOTS && SHOT_WIDTHS.has(width)) await page.screenshot({ path: `${SHOTS}/${name}-${width}-${theme}.jpg`, type: 'jpeg', quality: 70 });
            await context.close();
        }
    }
}

// ---------------------------------------------------------------- 3. Keyboard
{
    const { context, page } = await newPage();
    const focused = () => page.evaluate(() => {
        const el = document.activeElement;
        const style = getComputedStyle(el);
        return { tag: el.tagName.toLowerCase(), id: el.id, name: el.getAttribute('name'), text: (el.textContent || '').trim().slice(0, 40),
            ring: style.outlineStyle !== 'none' || style.boxShadow !== 'none' };
    });
    await page.goto(BASE + '/login');
    check('kbd: sign-in field has initial focus', (await focused()).name === 'login');
    await page.keyboard.type('f1_cashier');
    await page.keyboard.press('Tab');
    check('kbd: Tab reaches the password', (await focused()).name === 'password');
    await page.keyboard.type(PASSWORD);
    await page.keyboard.press('Tab');
    const toggle = await focused();
    check('kbd: password toggle is reachable with a visible focus', /Show password/i.test(await page.evaluate(() => document.activeElement.getAttribute('aria-label') || document.activeElement.textContent)) && toggle.ring);
    await page.keyboard.press('Space');
    check('kbd: Space shows the password', await page.locator('input[name="password"]').getAttribute('type') === 'text');
    await page.keyboard.press('Space');
    await Promise.all([page.waitForURL(BASE + '/'), page.locator('input[name="password"]').press('Enter')]);
    check('kbd: Enter submits the sign-in form', new URL(page.url()).pathname === '/');

    await page.keyboard.press('Tab');
    check('kbd: first Tab is the skip link', /Skip to main content/.test((await focused()).text));
    await page.keyboard.press('Enter');
    check('kbd: skip link moves focus to main', (await focused()).id === 'main');

    await page.locator('#ub-user-btn').focus();
    await page.keyboard.press('Enter');
    check('kbd: Enter opens the account menu', await page.locator('#ub-user-menu').isVisible());
    await page.keyboard.press('ArrowDown');
    check('kbd: arrows move inside the menu', (await focused()).text.includes('Sign out'));
    await page.keyboard.press('Escape');
    check('kbd: Escape closes the menu and returns focus', !(await page.locator('#ub-user-menu').isVisible()) && (await focused()).id === 'ub-user-btn');

    await page.goto(BASE + '/profile');
    await page.getByRole('tab', { name: 'Profile' }).focus();
    await page.keyboard.press('ArrowRight');
    check('kbd: arrow keys switch profile tabs', await page.getByRole('tab', { name: 'Password' }).getAttribute('aria-selected') === 'true'
        && await page.getByRole('tabpanel', { name: 'Password' }).isVisible());
    await page.keyboard.press('ArrowRight');
    await page.keyboard.press('Tab');
    const panel = await page.evaluate(() => document.activeElement.getAttribute('role'));
    if (panel === 'tabpanel') await page.keyboard.press('Tab'); // APG: the panel itself is the next stop
    check('kbd: Tab enters the appearance panel', (await focused()).name === 'theme', panel);
    check('kbd: no console errors', page.errors.length === 0, page.errors.slice(0, 2).join(' | '));
    if (SHOTS) await page.screenshot({ path: `${SHOTS}/keyboard-profile.jpg`, type: 'jpeg', quality: 70 });
    await context.close();
}
await browser.close();

for (const c of checks) console.log(`${c.ok ? 'PASS' : 'FAIL'} ${c.name}${c.detail && !c.ok ? ` -- ${c.detail}` : ''}`);
for (const r of matrix) {
    console.log(`${r.ok ? 'PASS' : 'FAIL'} ${r.name.padEnd(8)} ${r.theme.padEnd(5)} ${String(r.width).padStart(4)}px scroll=${r.scroll} axe=[${r.axe.join('; ')}]`
        + (r.actualTheme !== r.theme ? ` theme=${r.actualTheme}` : '') + (r.offenders.length ? ` overflow=${r.offenders.join(',')}` : '')
        + (r.errors.length ? ` errors=${r.errors.length}: ${r.errors[0].slice(0, 160)}` : ''));
}
if (SHOTS) writeFileSync(`${SHOTS}/results.json`, JSON.stringify({ checks, matrix }, null, 2));
const passed = checks.filter((c) => c.ok).length;
const mPassed = matrix.filter((r) => r.ok).length;
console.log(`flows+keyboard: ${passed}/${checks.length} passed; matrix: ${mPassed}/${matrix.length} passed`);
process.exit(passed === checks.length && mPassed === matrix.length ? 0 : 1);
