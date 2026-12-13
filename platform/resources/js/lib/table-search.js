// Live search inside a small table that a page script fills (2026-12-10): the rows are filtered
// while typing, without a request, because these detail lists (a sale's items, a customer's debts)
// have no search parameter on their API. Rows are re-filtered whenever the page script fills them.
//
// Markup: a wrapper with [data-table-filter] holding a [data-table-search] form with a search input,
// the table (its tbody holds the rows) and an optional [data-table-empty] note.
import { debounce } from './dom';

const fold = (text) => String(text ?? '').toLocaleLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');

export function initTableSearch(root) {
    const form = root.querySelector('[data-table-search]');
    const input = form?.querySelector('input[type="search"]');
    const body = root.querySelector('tbody');
    if (!form || !input || !body) return;
    const empty = root.querySelector('[data-table-empty]');

    form.addEventListener('submit', (event) => event.preventDefault());

    const apply = () => {
        const words = fold(input.value).split(/\s+/).filter(Boolean);
        let shown = 0;
        [...body.rows].forEach((row) => {
            const text = fold(row.textContent);
            const match = words.every((word) => text.includes(word));
            row.hidden = !match;
            if (match) shown += 1;
        });
        if (empty) empty.hidden = shown > 0 || body.rows.length === 0;
    };

    input.addEventListener('input', debounce(apply, 120));
    // The page script replaces the rows when the record loads or the page reloads its data.
    new MutationObserver(apply).observe(body, { childList: true });
}
