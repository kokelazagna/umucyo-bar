// App shell: off-canvas navigation below 1024 px, collapsible sidebar above it.
const KEY = 'ub-sidebar';
const WIDE = window.matchMedia('(min-width: 1024px)');

export function initNav() {
    const shell = document.querySelector('[data-ub-shell]');
    if (!shell) return;
    const toggle = shell.querySelector('[data-ub-nav-toggle]');
    const collapse = shell.querySelector('[data-ub-sidebar-toggle]');
    const sidebar = shell.querySelector('.ub-sidebar');

    const setOpen = (open, restoreFocus = true) => {
        shell.dataset.nav = open ? 'open' : 'closed';
        toggle?.setAttribute('aria-expanded', String(open));
        if (open) {
            sidebar?.querySelector('a, button')?.focus();
        } else if (restoreFocus) {
            toggle?.focus();
        }
    };

    const setCollapsed = (collapsed) => {
        shell.dataset.sidebar = collapsed ? 'collapsed' : 'expanded';
        if (!collapse) return;
        const label = collapsed ? 'Expand sidebar' : 'Collapse sidebar';
        collapse.setAttribute('aria-expanded', String(!collapsed));
        collapse.setAttribute('aria-label', label);
        collapse.setAttribute('title', label);
        collapse.querySelector('use')?.setAttribute('href', collapsed ? '#i-panel-left-open' : '#i-panel-left-close');
    };

    let stored = null;
    try { stored = localStorage.getItem(KEY); } catch { /* default */ }
    setCollapsed(stored === 'collapsed');

    toggle?.addEventListener('click', () => setOpen(shell.dataset.nav !== 'open'));
    shell.querySelector('[data-ub-nav-close]')?.addEventListener('click', () => setOpen(false));
    collapse?.addEventListener('click', () => {
        const next = shell.dataset.sidebar !== 'collapsed';
        setCollapsed(next);
        try { localStorage.setItem(KEY, next ? 'collapsed' : 'expanded'); } catch { /* not persisted */ }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && shell.dataset.nav === 'open') setOpen(false);
    });
    WIDE.addEventListener('change', () => { if (WIDE.matches && shell.dataset.nav === 'open') setOpen(false, false); });
}
