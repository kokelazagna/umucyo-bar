// Tabs (WAI-ARIA APG, automatic activation): arrows/Home/End move and select.
export function initTabs() {
    document.querySelectorAll('[data-ub-tabs]').forEach((root) => {
        const tabs = [...root.querySelectorAll('[role="tab"]')];
        const select = (tab, focus = true) => {
            tabs.forEach((other) => {
                const active = other === tab;
                other.setAttribute('aria-selected', String(active));
                other.tabIndex = active ? 0 : -1;
                const panel = document.getElementById(other.getAttribute('aria-controls'));
                if (panel) panel.hidden = !active;
            });
            if (focus) tab.focus();
        };
        tabs.forEach((tab, index) => {
            tab.addEventListener('click', () => select(tab));
            tab.addEventListener('keydown', (event) => {
                const next = { ArrowRight: index + 1, ArrowLeft: index - 1, Home: 0, End: tabs.length - 1 }[event.key];
                if (next === undefined) return;
                event.preventDefault();
                select(tabs[(next + tabs.length) % tabs.length]);
            });
        });
    });
}
