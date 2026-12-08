// Theme: Light / Dark / System (P-068). The inline head script applies it before the first paint;
// this module keeps it in sync, handles the menu and prints in light.
import { api } from '../api';

const KEY = 'ub-theme';
const root = document.documentElement;
const media = window.matchMedia('(prefers-color-scheme: dark)');
const ICONS = { light: 'sun', dark: 'moon', system: 'monitor' };

export function preference() {
    let stored = null;
    try { stored = localStorage.getItem(KEY); } catch { /* storage blocked: fall back */ }
    return stored || root.dataset.themePref || 'system';
}

function apply(pref) {
    const dark = pref === 'dark' || (pref === 'system' && media.matches);
    root.dataset.theme = dark ? 'dark' : 'light';
    document.querySelectorAll('[data-ub-theme-set]').forEach((item) => {
        // Menu radio items take aria-checked; plain buttons are toggle buttons (aria-pressed).
        const attribute = item.getAttribute('role') === 'menuitemradio' ? 'aria-checked' : 'aria-pressed';
        item.setAttribute(attribute, String(item.dataset.ubThemeSet === pref));
    });
    document.querySelectorAll('[data-ub-theme-radio] input[type="radio"]').forEach((input) => {
        input.checked = input.value === pref;
    });
    document.querySelectorAll('[data-ub-theme-menu] [aria-haspopup] use').forEach((use) => {
        use.setAttribute('href', `#i-${ICONS[pref] || 'monitor'}`);
    });
}

export async function setTheme(pref) {
    try { localStorage.setItem(KEY, pref); } catch { /* not persisted */ }
    apply(pref);
    // Signed in (F1): the choice is saved to the account (/auth/preferences) for every device.
    if (root.dataset.themeServer && root.dataset.themeServer !== pref) {
        root.dataset.themeServer = pref;
        await api('auth/preferences', { method: 'PUT', body: { theme: pref } });
    }
    // F1 listens to this to save the choice in /api/v1/auth/preferences.
    document.dispatchEvent(new CustomEvent('ub:theme', { detail: { theme: pref } }));
}

export function initTheme() {
    if (root.hasAttribute('data-theme-fixed')) return; // print pages keep their theme (always light)
    apply(preference());
    media.addEventListener('change', () => apply(preference()));
    document.addEventListener('click', (event) => {
        const item = event.target.closest('[data-ub-theme-set]');
        if (item) setTheme(item.dataset.ubThemeSet).catch(() => {});
    });
    document.addEventListener('change', (event) => {
        const input = event.target.closest('[data-ub-theme-radio] input[type="radio"]');
        if (!input) return;
        setTheme(input.value)
            .then(() => document.dispatchEvent(new CustomEvent('ub:toast', { detail: { message: 'Appearance saved.', variant: 'success' } })))
            .catch(() => {});
    });
    // Receipts and reports always print light.
    let before = null;
    window.addEventListener('beforeprint', () => { before = root.dataset.theme; root.dataset.theme = 'light'; });
    window.addEventListener('afterprint', () => { if (before) root.dataset.theme = before; });
}
