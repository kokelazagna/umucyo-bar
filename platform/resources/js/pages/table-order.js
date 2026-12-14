// D-105 "Take an order": products first (the shared catalogue), the round kept in the page, then one of
// the member's tables, then POST tables/orders (open + add + serve in one transaction). One idempotency
// key per attempt: a lost answer keeps the key, so pressing Send again can never send the round twice.
import { api } from '../api';
import { toast } from '../ui/toast';
import { money, number, cents } from '../lib/format';
import { fromTemplate, fill, uid, clientKey } from '../lib/dom';
import { createCatalogue } from '../lib/catalogue';
import { formAlert, lostAnswer } from '../lib/action-form';

const root = document.querySelector('[data-ub-table-order]');
if (root) init(root);

function init(root) {
    const q = (s) => root.querySelector(s);
    const el = {
        lines: q('[data-order-lines]'), empty: q('[data-order-empty]'), count: q('[data-order-count]'), total: q('[data-order-total]'),
        clear: q('[data-order-clear]'), table: q('[data-order-table]'), tableHint: q('[data-order-table-hint]'),
        send: q('[data-order-send]'), panel: q('[data-order-panel]'), noTables: q('[data-order-no-tables]'),
    };
    const state = { lines: [], tables: [], key: null, busy: false };
    let preselect = Number(root.dataset.preselect || 0);

    const catalogue = createCatalogue({
        reserved: (product) => state.lines.filter((l) => l.product.id === product.id).reduce((n, l) => n + l.qty * l.unit.factor, 0),
        onPick: (product, unit) => {
            const line = state.lines.find((l) => l.product.id === product.id && l.unit.id === unit.id);
            if (line) line.qty = Math.min(100000, line.qty + 1);
            else state.lines.push({ product, unit, qty: 1 });
            changed();
            catalogue.announce(`${product.name} (${unit.name}) added to the round.`);
        },
    });

    function changed() {
        state.key = null; // a different round is a different request
        formAlert(el.panel, '');
        const items = state.lines.reduce((n, l) => n + l.qty, 0);
        const total = state.lines.reduce((n, l) => n + cents(l.unit.price) * l.qty, 0);
        el.count.textContent = number(items);
        el.total.textContent = money(total / 100);
        el.empty.hidden = state.lines.length > 0;
        el.clear.disabled = !state.lines.length;
        el.lines.replaceChildren(...state.lines.map(lineNode));
        catalogue.render(); // stock left after this round
        renderSend();
    }

    function lineNode(line, index) {
        const node = fromTemplate('order-line');
        const label = `${line.product.name} (${line.unit.name})`;
        const short = catalogue.available(line.product) < 0;
        fill(node, {
            name: label,
            meta: `${money(line.unit.price)} · ${line.unit.name}${short ? ' · more than in stock' : ''}`,
            total: money((cents(line.unit.price) * line.qty) / 100),
            dec: `Decrease ${label}`, inc: `Increase ${label}`, remove: `Remove ${label}`,
        });
        if (short) node.querySelector('[data-field="meta"]').classList.add('ub-text-warning');
        const input = node.querySelector('[data-order-qty]');
        input.id = uid('order-qty');
        input.value = String(line.qty);
        const label2 = node.querySelector('[data-order-qty-label]');
        label2.htmlFor = input.id;
        label2.textContent = `Quantity of ${label}`;
        node.dataset.index = String(index);
        return node;
    }

    el.lines.addEventListener('click', (event) => {
        const item = event.target.closest('.ub-order-line');
        if (!item || state.busy) return;
        const index = Number(item.dataset.index);
        const step = event.target.closest('[data-order-step]');
        if (step) {
            const next = state.lines[index].qty + Number(step.dataset.orderStep);
            if (next < 1) state.lines.splice(index, 1);
            else state.lines[index].qty = Math.min(100000, next);
            changed();
            el.lines.querySelector(`[data-index="${index}"] [data-order-step="${step.dataset.orderStep}"]`)?.focus();
            return;
        }
        if (event.target.closest('[data-order-remove]')) {
            state.lines.splice(index, 1);
            changed();
            (el.lines.querySelector('[data-order-remove]') || q('[data-pos-search]'))?.focus();
        }
    });
    el.lines.addEventListener('change', (event) => {
        const input = event.target.closest('[data-order-qty]');
        if (!input || state.busy) return;
        const index = Number(input.closest('.ub-order-line').dataset.index);
        const qty = Math.floor(Number(input.value));
        if (!Number.isFinite(qty) || qty < 1) state.lines.splice(index, 1);
        else state.lines[index].qty = Math.min(100000, qty);
        changed();
    });
    el.clear.addEventListener('click', () => { if (!state.busy) { state.lines = []; changed(); } });

    // ---- Tables: GET tables answers only the member's tables for a waiter (D-105) ----
    async function loadTables() {
        try {
            const response = await api('tables');
            state.tables = (response.data || []).filter((t) => Number(t.active) && t.status !== 'out_of_service');
            const current = el.table.value || (preselect ? String(preselect) : '');
            const byArea = new Map();
            state.tables.forEach((t) => {
                if (!byArea.has(t.area_name)) byArea.set(t.area_name, []);
                byArea.get(t.area_name).push(t);
            });
            const groups = [...byArea.entries()].map(([area, tables]) => {
                const group = document.createElement('optgroup');
                group.label = area;
                group.append(...tables.map((t) => new Option(t.session_id
                    ? `${t.code} · open bill ${money(Number(t.sale_total || 0) - Number(t.sale_paid || 0))}${Number(t.draft_orders) ? ' · round being taken' : ''}`
                    : `${t.code} · free`, String(t.id))));
                return group;
            });
            el.table.replaceChildren(new Option(state.tables.length ? 'Choose a table' : 'No table available', ''), ...groups);
            if (state.tables.length === 1) el.table.value = String(state.tables[0].id);
            else if (current && state.tables.some((t) => String(t.id) === current)) el.table.value = current;
            preselect = 0;
            el.table.disabled = !state.tables.length;
            el.noTables.hidden = state.tables.length > 0;
            el.tableHint.textContent = state.tables.length === 1 ? 'Your only table is chosen.' : 'Only your tables are listed.';
        } catch (error) {
            el.table.replaceChildren(new Option('Tables could not be loaded', ''));
            toast(error.message, { variant: 'danger' });
        }
        renderSend();
    }
    el.table.addEventListener('change', () => { state.key = null; formAlert(el.panel, ''); renderSend(); });

    function renderSend() {
        const items = state.lines.reduce((n, l) => n + l.qty, 0);
        el.send.disabled = state.busy || !state.lines.length || !el.table.value;
        const label = el.send.querySelector('span:not(.ub-visually-hidden):last-child');
        if (label) label.textContent = items ? `Send order · ${number(items)} ${items === 1 ? 'item' : 'items'}` : 'Send order';
    }

    el.send.addEventListener('click', async () => {
        if (state.busy || !state.lines.length || !el.table.value) return;
        state.busy = true;
        renderSend();
        formAlert(el.panel, '');
        state.key ??= clientKey();
        const body = {
            table_id: Number(el.table.value),
            client_id: state.key,
            items: state.lines.map((l) => ({ product_id: l.product.id, unit_id: l.unit.id, quantity: l.qty })),
        };
        try {
            const response = await api('tables/orders', { method: 'POST', body });
            toast(response.message, { variant: 'success' });
            state.lines = [];
            changed();
            catalogue.load(); // stock after the order
        } catch (error) {
            if (error.status === 409 && error.body?.ref_id) {
                // The same round was already sent with this key (an earlier answer was lost).
                toast('This order was already sent.', { variant: 'info' });
                state.lines = [];
                changed();
            } else if (lostAnswer(error)) {
                formAlert(el.panel, 'The answer was lost. Press Send order again: the same order is never sent twice.');
            } else {
                formAlert(el.panel, Object.values(error.errors || {})[0]?.[0] || error.message);
                state.key = null;
            }
        } finally {
            state.busy = false;
            renderSend();
            loadTables();
        }
    });

    catalogue.load();
    loadTables();
}
