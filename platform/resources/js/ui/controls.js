// Small form behaviours: quantity stepper, search clear button, date-range presets, tooltips.
export function initControls() {
    document.querySelectorAll('[data-ub-stepper]').forEach((root) => {
        const input = root.querySelector('input');
        root.querySelectorAll('[data-step]').forEach((button) => {
            button.addEventListener('click', () => {
                const step = Number(button.dataset.step);
                const min = input.min === '' ? -Infinity : Number(input.min);
                const max = input.max === '' ? Infinity : Number(input.max);
                const value = Math.min(max, Math.max(min, (Number(input.value) || 0) + step));
                input.value = String(value);
                input.dispatchEvent(new Event('input', { bubbles: true }));
                input.dispatchEvent(new Event('change', { bubbles: true }));
            });
        });
    });

    document.querySelectorAll('[data-ub-search]').forEach((form) => {
        const input = form.querySelector('input[type="search"]');
        const clear = form.querySelector('[data-ub-search-clear]');
        if (!input || !clear) return;
        const sync = () => { clear.hidden = input.value === ''; };
        input.addEventListener('input', sync);
        clear.addEventListener('click', () => { input.value = ''; sync(); input.dispatchEvent(new Event('input', { bubbles: true })); input.focus(); });
        sync();
    });

    document.querySelectorAll('[data-ub-date-range]').forEach((root) => {
        const [from, to] = root.querySelectorAll('input[type="date"]');
        const presets = [...root.querySelectorAll('[data-from]')];
        const mark = () => presets.forEach((p) => p.setAttribute('aria-pressed', String(p.dataset.from === from.value && p.dataset.to === to.value)));
        presets.forEach((preset) => preset.addEventListener('click', () => {
            from.value = preset.dataset.from;
            to.value = preset.dataset.to;
            mark();
        }));
        from?.addEventListener('change', mark);
        to?.addEventListener('change', mark);
    });

    // Tooltips: describe the trigger, and Esc hides the bubble without moving focus (WCAG 1.4.13).
    document.querySelectorAll('[data-ub-tooltip]').forEach((root) => {
        const trigger = root.querySelector('a, button, input, select, textarea, [tabindex]');
        trigger?.setAttribute('aria-describedby', root.dataset.ubTooltip);
        root.addEventListener('keydown', (event) => { if (event.key === 'Escape') root.dataset.dismissed = ''; });
        const reset = () => { delete root.dataset.dismissed; };
        root.addEventListener('mouseleave', reset);
        root.addEventListener('focusout', reset);
    });
}
