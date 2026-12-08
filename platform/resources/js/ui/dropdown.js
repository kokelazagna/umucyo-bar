// Menu button (WAI-ARIA APG): Enter/Space/ArrowDown open, arrows/Home/End move, Esc closes, Tab leaves.
export function initDropdowns() {
    document.querySelectorAll('[data-ub-dropdown]').forEach((root) => {
        const button = root.querySelector('[aria-haspopup="menu"]');
        const menu = root.querySelector('[role="menu"]');
        if (!button || !menu) return;
        const items = () => [...menu.querySelectorAll('[role^="menuitem"]:not([disabled])')];

        const open = (focus = 'first') => {
            menu.hidden = false;
            button.setAttribute('aria-expanded', 'true');
            const list = items();
            const checked = list.find((item) => item.getAttribute('aria-checked') === 'true');
            (focus === 'last' ? list.at(-1) : checked || list[0])?.focus();
        };
        const close = (returnFocus = true) => {
            if (menu.hidden) return;
            menu.hidden = true;
            button.setAttribute('aria-expanded', 'false');
            if (returnFocus) button.focus();
        };

        button.addEventListener('click', () => (menu.hidden ? open() : close()));
        button.addEventListener('keydown', (event) => {
            if (event.key === 'ArrowDown') { event.preventDefault(); open(); }
            if (event.key === 'ArrowUp') { event.preventDefault(); open('last'); }
        });
        menu.addEventListener('keydown', (event) => {
            const list = items();
            const index = list.indexOf(document.activeElement);
            const move = { ArrowDown: index + 1, ArrowUp: index - 1, Home: 0, End: list.length - 1 }[event.key];
            if (move !== undefined) {
                event.preventDefault();
                list[(move + list.length) % list.length]?.focus();
            } else if (event.key === 'Escape') {
                event.preventDefault();
                close();
            } else if (event.key === 'Tab') {
                close(false);
            }
        });
        menu.addEventListener('click', (event) => { if (event.target.closest('[role^="menuitem"]')) close(); });
        document.addEventListener('click', (event) => { if (!root.contains(event.target)) close(false); });
    });
}
