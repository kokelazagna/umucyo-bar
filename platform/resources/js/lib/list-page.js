// A paginated list over one GET /api/v1 endpoint (F4): the filter form, the table body, the empty,
// error and loading states, the pager with rows per page and, optionally, bulk deactivate / activate.
// The filters, page and rows per page live in the URL so back/forward and links keep them.
// Markup (see resources/views/partials/list-*.blade.php):
//   [data-list-form]      filters, all live: text fields while typing (debounced), the others on change
//   [data-list-body]      tbody filled with render(row)
//   [data-list-empty]     shown when nothing matches; [data-list-error] + [data-list-retry]
//   [data-list-per-page]  rows per page, above the table (partials/list-size)
//   [data-list-pager]     under the table: [data-list-prev], [data-list-next], [data-list-page]
//   [data-list-select-all] header checkbox and [data-list-bulk] bar (partials/list-bulk), with bulk only
//
// Local mode (`local`): for short master lists whose API has no text search (categories, suppliers, a
// supplier's purchases). Every row the server filters allow is loaded once (100 a request, at most
// LOCAL_MAX rows), then search, local filters ([data-list-local] fields) and paging run in the page,
// so typing costs no request. Any other load (retry, after a save or a bulk action) fetches again.
//
// Bulk: records are never deleted (CLAUDE.md §9). Each selected record whose status is not the
// target is toggled through its own accepted endpoint, one after the other, at most BULK_MAX at a time.
import { api } from '../api';
import { toast } from '../ui/toast';
import { number } from './format';
import { hold, release } from './leave';

const PER_PAGE = [10, 25, 50, 100];
const SEARCH_DELAY = 350; // ms after the last key stroke
export const BULK_MAX = 25;
const LOCAL_MAX = 1000;

const fold = (text) => String(text ?? '').toLocaleLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');

/**
 * @param {{ root: Element, endpoint: string, render: (row: object) => Node, noun?: [string, string],
 *           perPage?: number, query?: () => object, onLoaded?: (response: object) => void,
 *           bulk?: { label: (row: object) => string, toggle: (row: object) => string },
 *           rows?: (response: object) => object[], meta?: (response: object) => object, onError?: () => void,
 *           urlState?: boolean,
 *           local?: { search: (row: object) => string, match?: (row: object, filters: object) => boolean } }} options
 */
export function createListPage({ root, endpoint, render, noun = ['item', 'items'], perPage: defaultPerPage = 25, query: extra, onLoaded, onError, bulk, rows: rowsOf = (r) => r.data, meta: metaOf = (r) => r.meta, local, urlState = true }) {
    const q = (selector) => root.querySelector(selector);
    const form = q('[data-list-form]');
    const body = q('[data-list-body]');
    const empty = q('[data-list-empty]');
    const error = q('[data-list-error]');
    const pager = q('[data-list-pager]');
    const pageText = q('[data-list-page]');
    const prev = q('[data-list-prev]');
    const next = q('[data-list-next]');
    const pages = q('[data-list-pages]');
    const sizeSelect = q('[data-list-per-page]');
    const fields = form ? [...form.elements].filter((el) => el.name && el.type !== 'submit' && el.type !== 'reset') : [];
    let page = 1;
    let perPage = defaultPerPage;
    let request = null;

    const value = (el) => (el.type === 'checkbox' ? (el.checked ? '1' : '') : el.value.trim());
    // urlState false: a secondary list on a page with several (a customer's debts and payments) keeps its
    // filters and page to itself, so the lists never overwrite each other in the URL.
    const params = new URLSearchParams(urlState ? window.location.search : '');
    fields.forEach((el) => {
        if (!params.has(el.name)) return;
        if (el.type === 'checkbox') el.checked = params.get(el.name) === '1';
        else el.value = params.get(el.name);
    });
    page = Math.max(1, Number(params.get('page')) || 1);
    if (PER_PAGE.includes(Number(params.get('per_page')))) perPage = Number(params.get('per_page'));
    if (sizeSelect) sizeSelect.value = String(perPage);

    const selection = bulk ? createBulk() : null;
    const isLocal = (el) => el.hasAttribute('data-list-local');
    let cache = null; // local mode: { key, rows, first, capped }

    async function fetchAll(serverFilters, signal) {
        const key = JSON.stringify(serverFilters);
        if (cache?.key === key) return cache;
        const all = [];
        let first = null;
        for (let pageNo = 1; all.length < LOCAL_MAX; pageNo += 1) {
            const response = await api(endpoint, { query: { ...serverFilters, page: pageNo, per_page: 100 }, signal });
            first ||= response;
            const batch = rowsOf(response);
            all.push(...batch);
            const total = Number(response.meta?.total ?? all.length);
            if (batch.length < 100 || all.length >= total) break;
        }
        cache = { key, rows: all.slice(0, LOCAL_MAX), first, capped: all.length >= LOCAL_MAX };
        return cache;
    }

    function localPage(source, filters) {
        const words = fold(filters.q).split(/\s+/).filter(Boolean);
        const matched = source.rows.filter((row) => {
            const text = fold(local.search(row));
            return words.every((w) => text.includes(w)) && (!local.match || local.match(row, filters));
        });
        const total = matched.length;
        const last = Math.max(1, Math.ceil(total / perPage));
        const current = Math.min(page, last);
        page = current;
        return { ...source.first, data: matched.slice((current - 1) * perPage, current * perPage), meta: { current_page: current, last_page: last, total } };
    }

    async function load({ fresh = true } = {}) {
        request?.abort();
        request = new AbortController();
        if (fresh) cache = null;
        const filters = Object.fromEntries(fields.map((el) => [el.name, value(el)]).filter(([, v]) => v !== ''));
        const url = new URLSearchParams({
            ...filters,
            ...(page > 1 ? { page: String(page) } : {}),
            ...(perPage !== defaultPerPage ? { per_page: String(perPage) } : {}),
        });
        if (urlState) window.history.replaceState(null, '', url.toString() ? `?${url}` : window.location.pathname);
        error.hidden = true;
        body.closest('table')?.setAttribute('aria-busy', 'true');
        try {
            let response;
            if (local) {
                const server = Object.fromEntries(fields.filter((el) => !isLocal(el) && el.name !== 'q').map((el) => [el.name, value(el)]).filter(([, v]) => v !== ''));
                response = localPage(await fetchAll({ ...server, ...(extra ? extra() : {}) }, request.signal), filters);
            } else {
                response = await api(endpoint, { query: { ...filters, ...(extra ? extra() : {}), page, per_page: perPage }, signal: request.signal });
            }
            const list = local ? response.data : rowsOf(response);
            const meta = local ? response.meta : metaOf(response);
            const { current_page: current, total } = meta;
            const last = meta.last_page ?? Math.max(1, Math.ceil(total / (meta.per_page || perPage)));
            if (current > last && last >= 1) { page = last; load({ fresh: false }); return; }
            selection?.clear();
            body.replaceChildren(...list.map((row) => (selection ? selection.wrap(row, render(row)) : render(row))));
            selection?.refresh();
            empty.hidden = list.length > 0;
            // The pager is always shown with rows (page count, rows per page); Previous/Next are disabled at the ends.
            pager.hidden = total === 0;
            const first = total === 0 ? 0 : (current - 1) * perPage + 1;
            pageText.textContent = `Showing ${number(first)}–${number(first + list.length - 1)} of ${number(total)} ${total === 1 ? noun[0] : noun[1]}`
                + (local && cache?.capped ? ` (searching the first ${number(LOCAL_MAX)})` : '');
            renderPages(current, last);
            prev.disabled = current <= 1;
            next.disabled = current >= last;
            onLoaded?.(response);
        } catch (e) {
            if (e?.name === 'AbortError' || e?.isSessionExpired) return;
            selection?.clear();
            body.replaceChildren();
            selection?.refresh();
            pager.hidden = true;
            empty.hidden = true;
            error.hidden = false;
            onError?.();
        } finally {
            body.closest('table')?.removeAttribute('aria-busy');
        }
    }

    // Page numbers: the first, the last and two around the current one, with "…" for the gaps.
    function renderPages(current, last) {
        if (!pages) return;
        const wanted = [...new Set([1, last, current - 1, current, current + 1].filter((n) => n >= 1 && n <= last))].sort((a, b) => a - b);
        const items = [];
        wanted.forEach((n, i) => {
            if (i > 0 && n - wanted[i - 1] > 1) {
                const gap = document.createElement('li');
                gap.className = 'ub-pager__gap';
                gap.setAttribute('aria-hidden', 'true');
                gap.textContent = '…';
                items.push(gap);
            }
            const li = document.createElement('li');
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'ub-pager__page ub-num';
            button.textContent = number(n);
            button.setAttribute('aria-label', `Page ${n}`);
            if (n === current) button.setAttribute('aria-current', 'page');
            button.addEventListener('click', () => { if (n !== page) { page = n; load({ fresh: false }); } });
            li.append(button);
            items.push(li);
        });
        pages.replaceChildren(...items);
    }

    // Live filters: text and search fields reload while typing (after a short pause, so a word costs one
    // or two requests under the API limit), Enter reloads at once; selects, switches and dates on change.
    let typing = null;
    const reloadNow = () => { clearTimeout(typing); page = 1; load({ fresh: false }); };
    form?.addEventListener('submit', (event) => { event.preventDefault(); reloadNow(); });
    // Reset also brings rows per page back to its default (the field sits in the filter toolbar).
    form?.addEventListener('reset', () => { setTimeout(() => { if (sizeSelect) perPage = Number(sizeSelect.value) || defaultPerPage; reloadNow(); }); });
    // In local mode a text field filters at once (no request); otherwise after a short pause.
    const delay = local ? 120 : SEARCH_DELAY;
    fields.forEach((el) => {
        if (el.tagName === 'SELECT' || ['checkbox', 'radio', 'date', 'month', 'number'].includes(el.type)) {
            el.addEventListener('change', reloadNow);
            return;
        }
        el.addEventListener('input', () => { clearTimeout(typing); typing = setTimeout(reloadNow, delay); });
        el.addEventListener('keydown', (event) => { if (event.key === 'Enter') { event.preventDefault(); reloadNow(); } });
    });
    prev.addEventListener('click', () => { page = Math.max(1, page - 1); load({ fresh: false }); });
    next.addEventListener('click', () => { page += 1; load({ fresh: false }); });
    sizeSelect?.addEventListener('change', () => { perPage = Number(sizeSelect.value) || defaultPerPage; page = 1; load({ fresh: false }); });
    q('[data-list-retry]')?.addEventListener('click', () => load());

    // ------------------------------------------------------------------ bulk selection
    function createBulk() {
        const all = q('[data-list-select-all]');
        const bar = q('[data-list-bulk]');
        const count = q('[data-list-bulk-count]');
        const dialog = document.getElementById('list-bulk-confirm');
        const confirmForm = dialog.querySelector('[data-list-bulk-form]');
        const text = dialog.querySelector('[data-list-bulk-text]');
        const progress = dialog.querySelector('[data-list-bulk-progress]');
        const submit = dialog.querySelector('[data-list-bulk-submit]');
        const title = dialog.querySelector('.ub-card__title');
        const rows = new Map();
        let action = 'deactivate';
        let running = false;

        const boxes = () => [...body.querySelectorAll('[data-list-select]')];
        const selected = () => boxes().filter((box) => box.checked).map((box) => rows.get(box.value));

        function refresh() {
            const list = boxes();
            const n = list.filter((box) => box.checked).length;
            bar.hidden = n === 0;
            count.textContent = `${number(n)} ${n === 1 ? noun[0] : noun[1]} selected`;
            all.checked = n > 0 && n === list.length;
            all.indeterminate = n > 0 && n < list.length;
            all.disabled = list.length === 0;
        }

        all.addEventListener('change', () => { boxes().forEach((box) => { box.checked = all.checked; }); refresh(); });
        body.addEventListener('change', (event) => { if (event.target.matches('[data-list-select]')) refresh(); });
        q('[data-list-bulk-clear]').addEventListener('click', () => { boxes().forEach((box) => { box.checked = false; }); refresh(); all.focus(); });

        let picked = [];
        // Fills the confirmation for these rows; the dialog itself opens through data-ub-open (focus returns to the opener).
        function prepare(verbAction, rowsToChange, single = false) {
            action = verbAction;
            const target = action === 'activate' ? 'active' : 'inactive';
            const todo = rowsToChange.filter((row) => row.status !== target);
            picked = todo;
            const verb = action === 'activate' ? 'Activate' : 'Deactivate';
            title.textContent = single ? `${verb} ${bulk.label(rowsToChange[0])}` : `${verb} ${noun[1]}`;
            submit.querySelector('span').textContent = verb;
            submit.disabled = todo.length === 0 || todo.length > BULK_MAX;
            progress.hidden = true;
            const already = rowsToChange.length - todo.length;
            const skip = already > 0 ? ` ${number(already)} already ${target === 'active' ? 'active' : 'inactive'} and left as they are.` : '';
            if (single) text.textContent = action === 'activate'
                ? `${bulk.label(rowsToChange[0])} becomes available again.`
                : `${bulk.label(rowsToChange[0])} stays in the history but can no longer be chosen. Nothing is deleted.`;
            else if (todo.length === 0) text.textContent = `All the selected ${noun[1]} are already ${target === 'active' ? 'active' : 'inactive'}.`;
            else if (todo.length > BULK_MAX) text.textContent = `At most ${BULK_MAX} ${noun[1]} can be changed at a time. Select fewer, then try again.`;
            else text.textContent = action === 'activate'
                ? `${verb} ${number(todo.length)} ${todo.length === 1 ? noun[0] : noun[1]}? They become available again.${skip}`
                : `${verb} ${number(todo.length)} ${todo.length === 1 ? noun[0] : noun[1]}? They stay in the history but can no longer be chosen. Nothing is deleted.${skip}`;
        }

        bar.querySelectorAll('[data-list-bulk-action]').forEach((button) => {
            button.setAttribute('data-ub-open', 'list-bulk-confirm');
            button.addEventListener('click', () => prepare(button.dataset.listBulkAction, selected()));
        });

        dialog.addEventListener('cancel', (event) => { if (running) event.preventDefault(); });
        confirmForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (running) return;
            const todo = picked.slice(0, BULK_MAX);
            if (todo.length === 0) return;
            running = true;
            hold(submit);
            progress.hidden = false;
            let done = 0;
            const failed = [];
            for (const row of todo) {
                progress.textContent = `Working… ${number(done + failed.length + 1)} of ${number(todo.length)}`;
                try {
                    await api(bulk.toggle(row), { method: 'POST' });
                    done += 1;
                } catch (e) {
                    if (e?.isSessionExpired) break;
                    failed.push(bulk.label(row));
                }
            }
            running = false;
            release(submit);
            dialog.close();
            const past = action === 'activate' ? 'activated' : 'deactivated';
            if (done > 0) toast(`${number(done)} ${done === 1 ? noun[0] : noun[1]} ${past}.`, { variant: 'success' });
            if (failed.length > 0) toast(`Not changed: ${failed.join(', ')}. Try again.`, { variant: 'danger' });
            load();
        });

        return {
            clear() { rows.clear(); },
            refresh,
            wrap(row, tr) {
                rows.set(String(row.id), row);
                const cell = document.createElement('td');
                cell.className = 'ub-table__select';
                const label = document.createElement('label');
                label.className = 'ub-check';
                const box = document.createElement('input');
                box.type = 'checkbox';
                box.value = String(row.id);
                box.dataset.listSelect = '';
                box.setAttribute('aria-label', `Select ${bulk.label(row)}`);
                label.append(box);
                cell.append(label);
                tr.prepend(cell);
                // Row action: one deactivate / activate button per row ([data-row-toggle], partials/row-actions).
                const toggle = tr.querySelector('[data-row-toggle]');
                if (toggle) {
                    const active = row.status === 'active';
                    const verb = active ? 'Deactivate' : 'Activate';
                    toggle.setAttribute('aria-label', `${verb} ${bulk.label(row)}`);
                    toggle.title = verb;
                    toggle.classList.toggle('ub-row-action--danger', active);
                    toggle.querySelector('use')?.setAttribute('href', `#i-${active ? 'ban' : 'circle-check'}`);
                    toggle.setAttribute('data-ub-open', 'list-bulk-confirm');
                    toggle.addEventListener('click', () => prepare(active ? 'deactivate' : 'activate', [row], true));
                }
                return tr;
            },
        };
    }

    return { load: () => load(), reset: () => { page = 1; return load(); } };
}

/**
 * Completes the actions cell of a row (partials/row-actions): links and accessible names with the record's name.
 * @param {HTMLElement} tr
 * @param {{ name: string, view?: string, edit?: string }} options
 */
export function rowActions(tr, { name, view, edit }) {
    const viewEl = tr.querySelector('[data-row-view]');
    if (viewEl) {
        if (view && viewEl.tagName === 'A') viewEl.href = view;
        viewEl.setAttribute('aria-label', `View ${name}`);
    }
    const editEl = tr.querySelector('[data-row-edit]');
    if (editEl) {
        if (edit) editEl.href = edit;
        editEl.setAttribute('aria-label', `Edit ${name}`);
    }
    return tr;
}
