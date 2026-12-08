// F0 keyboard walkthrough (acceptance criterion 6): skip link, tabs, menu button, dialog, sidebar, toast.
// node tests/Browser/f0-keyboard.mjs http://localhost:8000
import { chromium } from '@playwright/test';
import { AxeBuilder } from '@axe-core/playwright';

const BASE = process.argv[2] || 'http://localhost:8000';
const browser = await chromium.launch();
const checks = [];
const check = (name, ok, detail = '') => checks.push({ name, ok: Boolean(ok), detail });
const focused = (page) => page.evaluate(() => {
    const el = document.activeElement;
    return el ? `${el.tagName.toLowerCase()}#${el.id}|${el.getAttribute('aria-label') || el.textContent.trim().slice(0, 30)}` : '';
});
const seriousAxe = async (page, include) => (await new AxeBuilder({ page }).include(include).withTags(['wcag2a', 'wcag2aa', 'wcag22aa']).analyze())
    .violations.filter((v) => ['serious', 'critical'].includes(v.impact)).map((v) => v.id);

let page = await (await browser.newContext({ viewport: { width: 1440, height: 900 } })).newPage();
await page.goto(`${BASE}/_ui`, { waitUntil: 'networkidle' });

// Skip link is the first stop and moves focus to <main>.
await page.keyboard.press('Tab');
check('first Tab reaches the skip link', (await focused(page)).includes('Skip to main content'));
await page.keyboard.press('Enter');
check('skip link focuses main', (await focused(page)).startsWith('main#main'));

// Tabs: arrow keys move selection and focus.
await page.focus('#demo-tabs-overview-tab');
await page.keyboard.press('ArrowRight');
check('ArrowRight selects the next tab', await page.getAttribute('#demo-tabs-units-tab', 'aria-selected') === 'true' && (await focused(page)).includes('demo-tabs-units-tab'));
check('its panel is shown, the other hidden', !(await page.isHidden('#demo-tabs-units-panel')) && await page.isHidden('#demo-tabs-overview-panel'));
await page.keyboard.press('End');
check('End selects the last tab', await page.getAttribute('#demo-tabs-history-tab', 'aria-selected') === 'true');

// Menu button.
await page.focus('#demo-menu-btn');
await page.keyboard.press('ArrowDown');
check('ArrowDown opens the menu', await page.getAttribute('#demo-menu-btn', 'aria-expanded') === 'true');
check('focus is on the first item', (await focused(page)).includes('Edit'));
check('open menu: no serious axe issue', (await seriousAxe(page, '#demo-menu-menu')).length === 0);
await page.keyboard.press('ArrowUp');
check('ArrowUp wraps to the last item', (await focused(page)).includes('Cancel sale'));
await page.keyboard.press('Escape');
check('Esc closes the menu and returns focus', await page.getAttribute('#demo-menu-btn', 'aria-expanded') === 'false' && (await focused(page)).startsWith('button#demo-menu-btn'));

// Modal: opens, traps focus, Esc closes, focus returns.
const opener = page.locator('[data-ub-open="demo-modal"]');
await opener.focus();
await page.keyboard.press('Enter');
check('modal opens', await page.evaluate(() => document.getElementById('demo-modal').open));
check('focus moves into the modal', await page.evaluate(() => document.getElementById('demo-modal').contains(document.activeElement)));
check('open modal: no serious axe issue', (await seriousAxe(page, '#demo-modal')).length === 0);
for (let i = 0; i < 8; i++) await page.keyboard.press('Tab');
check('Tab stays inside the modal', await page.evaluate(() => document.getElementById('demo-modal').contains(document.activeElement) || document.activeElement === document.body));
await page.keyboard.press('Escape');
check('Esc closes the modal', !(await page.evaluate(() => document.getElementById('demo-modal').open)));
check('focus returns to the opener', await opener.evaluate((el) => el === document.activeElement));

// Confirm dialog: Cancel has the initial focus.
await page.locator('[data-ub-open="demo-confirm"]').click();
check('confirm dialog focuses Cancel first', (await focused(page)).includes('Keep sale'));
await page.keyboard.press('Escape');

// Toast: danger stays, info leaves.
await page.locator('[data-demo-toast="danger"]').click();
await page.locator('[data-demo-toast="info"]').click();
check('error toast is role=alert', await page.locator('#ub-toasts .ub-toast--danger[role="alert"]').count() === 1);
await page.waitForTimeout(5600);
check('info toast leaves after 5 s, error stays', await page.locator('#ub-toasts .ub-toast').count() === 1);

// Sidebar collapse is remembered.
await page.locator('[data-ub-sidebar-toggle]').click();
check('sidebar collapses', await page.getAttribute('[data-ub-shell]', 'data-sidebar') === 'collapsed');
await page.reload({ waitUntil: 'networkidle' });
check('collapse survives reload', await page.getAttribute('[data-ub-shell]', 'data-sidebar') === 'collapsed');
check('collapsed nav links keep their names', await page.locator('.ub-sidebar__link').first().evaluate((el) => el.textContent.trim().length > 0));

// Mobile: off-canvas navigation opens, Esc closes and returns focus.
page = await (await browser.newContext({ viewport: { width: 375, height: 812 } })).newPage();
await page.goto(`${BASE}/_ui/reference`, { waitUntil: 'networkidle' });
check('sidebar is hidden on mobile', !(await page.locator('.ub-sidebar').isVisible()));
await page.locator('[data-ub-nav-toggle]').focus();
await page.keyboard.press('Enter');
check('menu button opens the navigation', await page.getAttribute('[data-ub-shell]', 'data-nav') === 'open' && await page.locator('.ub-sidebar').isVisible());
await page.waitForTimeout(400);
check('focus moves into the navigation', await page.evaluate(() => document.querySelector('.ub-sidebar').contains(document.activeElement)));
await page.keyboard.press('Escape');
check('Esc closes it and focus returns to the menu button', await page.getAttribute('[data-ub-shell]', 'data-nav') === 'closed' && (await focused(page)).includes('Open menu'));

// Reduced motion: animations collapse.
const ctx = await browser.newContext({ reducedMotion: 'reduce' });
page = await ctx.newPage();
await page.goto(`${BASE}/_ui`, { waitUntil: 'networkidle' });
const duration = await page.evaluate(() => getComputedStyle(document.querySelector('.ub-spinner')).animationDuration);
check('reduced motion slows/stops the spinner animation', duration !== '0.8s' && duration !== '0.75s', duration);

await browser.close();
for (const c of checks) console.log(`${c.ok ? 'PASS' : 'FAIL'} ${c.name}${c.detail ? ` (${c.detail})` : ''}`);
console.log(`${checks.filter((c) => c.ok).length}/${checks.length} passed`);
process.exit(checks.every((c) => c.ok) ? 0 : 1);
