// D-105 "Take an order": products first (the shared catalogue), the round kept in the page, then one of
// the member's tables, then POST tables/orders (open + add + serve in one transaction). One idempotency
// key per attempt. Without the connection (F7b) the order is saved on this device and sent later with the
// same key, also when only the answer was lost, so it can never be served twice.
import { api, ApiError } from '../api';
import { toast } from '../ui/toast';
import { money, number, cents } from '../lib/format';
import { fromTemplate, fill, uid, clientKey } from '../lib/dom';
import { createCatalogue } from '../lib/catalogue';
import { formAlert, lostAnswer } from '../lib/action-form';
import { isOnline, save, keep, kept, waitingItems } from '../offline';
import { localTable, orderTarget, dueOn } from '../offline/floor';

const root = document.querySelector('[data-ub-table-order]');
if (root) init(root);

function init(root) {
    const q = (s) => root.querySelector(s);
    const el = {
        lines: q('[data-order-lines]'), empty: q('[data-order-empty]'), count: q('[data-order-count]'), total: q('[data-order-total]'),
        clear: q('[data-order-clear]'), table: q('[data-order-table]'), tableHint: q('[data-order-table-hint]'),
        offline: q('[data-order-offline]'), send: q('[data-order-send]'), panel: q('[data-order-panel]'), noTables: q('[data-order-no-tables]'),
    };
    const state = { lines: [], tables: [], key: null, busy: false };
    let preselect = Number(new URLSearchParams(window.location.search).get('table') || 0); // also on the kept page

    const catalogue = createCatalogue({
        reserved: (product) => state.lines.filter((l) => l.product.id === product.id).reduce((n, l) => n + l.qty * l.unit.factor, 0),
        onPick: (product, unit) => {
            const line = state.lines.find((l) => l.product.id === product.id && l.unit.id === unit.id);
            if (line) line.qty = Math.min(100000, line.qty + 1);
            else state.lines.push({ product, unit, qty: 1 });
            changed();
            catalogue.announce(`${product.name} (${unit.name}) added to the round.`);
        },
        onLoaded: restoreDraft,
    });

    // The round survives a reload (this browser tab only), like the order of the point of sale.
    const DRAFT = 'ub-table-order';
    let restored = false;
    function restoreDraft() {
        if (restored) return;
        restored = true;
        if (state.lines.length) return;
        JSON.parse(sessionStorage.getItem(DRAFT) || '[]').forEach(([productId, unitId, qty]) => {
            const product = catalogue.find(productId);
            const unit = product?.units.find((u) => u.id === unitId);
            if (unit) state.lines.push({ product, unit, qty });
        });
        if (state.lines.length) changed();
    }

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
        if (state.lines.length) sessionStorage.setItem(DRAFT, JSON.stringify(state.lines.map((l) => [l.product.id, l.unit.id, l.qty])));
        else sessionStorage.removeItem(DRAFT);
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

    function tableText(t) {
        const here = localTable(t.id, Number(t.session_id || 0));
        const waits = here.orders ? ` · ${here.orders} ${here.orders === 1 ? 'order' : 'orders'} waiting here` : '';
        if (here.closed) return `${t.code} · paid on this device${waits}`;
        if (!t.session_id) return `${t.code} · ${here.orders ? 'new bill' : 'free'}${waits}`;
        return `${t.code} · open bill ${money(dueOn(t) / 100)}${Number(t.draft_orders) && !here.drafts.length ? ' · round being taken' : ''}${waits}`;
    }

    // ---- Tables: GET tables answers only the member's tables for a waiter (D-105) ----
    async function loadTables() {
        try {
            const response = await api('tables', { timeout: 10000 }).then((r) => { keep('floor', r); return r; }, async (error) => {
                const last = error.isNetwork ? await kept('floor') : null;
                if (!last) throw error;
                return last;
            });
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
                group.append(...tables.map((t) => new Option(tableText(t), String(t.id))));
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

    /** Save the order on this device. A lost answer keeps its key: the server runs it once. */
    async function saveHere(body, row) {
        const here = localTable(row.id, Number(row.session_id || 0));
        const short = state.lines.find((l) => catalogue.available(l.product) < 0);
        if (!isOnline() && short) { formAlert(el.panel, `Not enough ${short.product.name} in stock on this device.`); return; }
        if (Number(row.draft_orders) && !here.closed && !here.drafts.length) {
            formAlert(el.panel, `A round is being taken on the tab of table ${row.code}. Open that tab from Tables and send the round there.`);
            return;
        }
        const stock = new Map();
        state.lines.forEach((l) => stock.set(l.product.id, (stock.get(l.product.id) || 0) + l.qty * l.unit.factor));
        const amount = state.lines.reduce((n, l) => n + cents(l.unit.price) * l.qty, 0);
        await save({
            type: 'table_order', clientId: body.client_id, title: `Order · table ${row.code} · ${money(amount / 100)}`,
            summary: state.lines.map((l) => `${l.qty} × ${l.product.name} (${l.unit.name})`).join(', '), stock: [...stock],
            payload: { ...orderTarget(row), items: body.items },
            table: { id: row.id, code: row.code, session: here.closed ? 0 : Number(row.session_id || 0), amount,
                lines: state.lines.map((l) => ({ product_name: l.product.name, unit_name: l.unit.name, quantity: l.qty, unit_price: l.unit.price })) },
        });
        toast(isOnline() ? `Order for table ${row.code} is being sent.` : `Order for table ${row.code} saved on this device. It is sent when the connection is back.`, { variant: 'success' });
        state.lines = [];
        changed();
        catalogue.load();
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
        const row = state.tables.find((t) => t.id === body.table_id);
        try {
            // Work of this table that still waits here goes first (a payment, so this order opens a new bill).
            if (!isOnline() || waitingItems().some((i) => Number(i.table?.id) === row.id)) { await saveHere(body, row); return; }
            const response = await api('tables/orders', { method: 'POST', body, timeout: 20000 });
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
            } else if (error.isNetwork) {
                await saveHere(body, row).catch(() => formAlert(el.panel, 'This order could not be saved on this device. Keep it on the screen and send it when the connection is back.'));
            } else if (!(error instanceof ApiError)) {
                formAlert(el.panel, 'This order could not be saved on this device. Keep it on the screen and send it when the connection is back.');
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

    document.addEventListener('ub:offline-change', () => { el.offline.hidden = isOnline(); if (isOnline()) { loadTables(); catalogue.load(); } });
    document.addEventListener('ub:offline-sent', () => { loadTables(); catalogue.load(); });
    el.offline.hidden = isOnline();

    catalogue.load();
    loadTables();
}
