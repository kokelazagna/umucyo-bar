// Theme: Light / Dark / System (P-068). The inline head script applies it before the first paint;
// this module keeps it in sync, handles the menu and prints in light.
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
    document.querySelectorAll('[data-ub-theme-menu] [aria-haspopup] use').forEach((use) => {
        use.setAttribute('href', `#i-${ICONS[pref] || 'monitor'}`);
    });
}

export function setTheme(pref) {
    try { localStorage.setItem(KEY, pref); } catch { /* not persisted */ }
    apply(pref);
    // F1 listens to this to save the choice in /api/v1/auth/preferences.
    document.dispatchEvent(new CustomEvent('ub:theme', { detail: { theme: pref } }));
}

export function initTheme() {
    apply(preference());
    media.addEventListener('change', () => apply(preference()));
    document.addEventListener('click', (event) => {
        const item = event.target.closest('[data-ub-theme-set]');
        if (item) setTheme(item.dataset.ubThemeSet);
    });
    // Receipts and reports always print light.
    let before = null;
    window.addEventListener('beforeprint', () => { before = root.dataset.theme; root.dataset.theme = 'light'; });
    window.addEventListener('afterprint', () => { if (before) root.dataset.theme = before; });
}
