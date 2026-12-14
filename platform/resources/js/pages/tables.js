// F2b tables and tabs (D-067/D-068): the floor (GET tables, POST table-sessions) and one tab
// (GET table-sessions/{id} plus its draft-round, serve, settle, close and manager actions).
// Every write answers the whole tab, which is re-rendered as the server saved it. Totals shown
// before a payment are a preview; the server decides. Online only until F7.
import { api } from '../api';
import { toast } from '../ui/toast';
import { money, number, cents } from '../lib/format';
import { fromTemplate, fill, uid, clientKey, fieldError, clearFieldErrors } from '../lib/dom';
import { createCatalogue } from '../lib/catalogue';
import { createPaymentPanel } from '../lib/payment-panel';
import { createCashSession } from '../lib/cash-session';

const hhmm = (value) => String(value || '').slice(11, 16);

// ================================================================== floor
const floor = document.querySelector('[data-ub-floor]');
if (floor) initFloor(floor);

function initFloor(root) {
    const q = (selector) => root.ownerDocument.querySelector(selector);
    const el = {
        areas: q('[data-floor-areas]'), openOnly: q('[data-floor-open-only]'), summary: q('[data-floor-summary]'),
        body: q('[data-floor-body]'), empty: q('[data-floor-empty]'), noneOpen: q('[data-floor-none-open]'), error: q('[data-floor-error]'),
        dialog: q('#floor-open-tab'), form: q('[data-floor-open-form]'), text: q('[data-floor-open-text]'), waiter: q('[data-floor-waiter]'),
        submit: q('[data-floor-open-submit]'),
    };
    const alertBox = el.form.querySelector('[data-ub-form-error]');
    const alertText = el.form.querySelector('[data-ub-form-error-text]');
    const state = { tables: [], staff: [], waiters: [], assignments: [], area: 0, picked: null, saving: false };
    // D-105: the waiters given to a table: on the table itself and on its area (each once).
    const waitersOf = (table) => {
        const rows = state.assignments.filter((a) => Number(a.table_id) === Number(table.id) || Number(a.area_id) === Number(table.area_id));
        return rows.filter((a, i) => rows.findIndex((b) => Number(b.user_id) === Number(a.user_id)) === i);
    };
    const params = new URLSearchParams(window.location.search);
    state.area = Number(params.get('area')) || 0;
    el.openOnly.checked = params.get('open') === '1';

    async function load() {
        el.error.hidden = true;
        el.body.setAttribute('aria-busy', 'true');
        try {
            const response = await api('tables');
            state.tables = response.data;
            state.staff = response.staff || [];
            state.waiters = response.waiters || [];
            state.assignments = response.assignments || [];
            render();
        } catch (error) {
            if (error?.isSessionExpired) return;
            el.body.replaceChildren();
            el.error.hidden = false;
        } finally {
            el.body.removeAttribute('aria-busy');
        }
    }

    function areas() {
        const map = new Map();
        state.tables.forEach((t) => { if (!map.has(t.area_id)) map.set(t.area_id, t.area_name); });
        return [...map.entries()];
    }

    function render() {
        const list = areas();
        const chip = (id, label) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'ub-chip';
            button.dataset.area = String(id);
            button.setAttribute('aria-pressed', String(state.area === id));
            button.textContent = label;
            return button;
        };
        el.areas.replaceChildren(chip(0, 'All areas'), ...list.map(([id, name]) => chip(id, name)));
        el.areas.hidden = list.length < 2;

        const open = state.tables.filter((t) => t.session_id);
        const due = open.reduce((sum, t) => sum + Math.max(0, cents(t.sale_total || 0) - cents(t.sale_paid || 0)), 0);
        const usable = state.tables.filter((t) => !t.session_id && Number(t.active) === 1 && t.status !== 'out_of_service');
        const drafts = open.filter((t) => Number(t.draft_orders) > 0).length;
        const stats = { open: number(open.length), due: money(due / 100), drafts: number(drafts), free: number(usable.length) };
        Object.entries(stats).forEach(([key, value]) => { const target = root.querySelector(`[data-floor-stat="${key}"]`); if (target) target.textContent = value; });
        el.summary.textContent = state.tables.length
            ? `${number(open.length)} open ${open.length === 1 ? 'tab' : 'tabs'} · ${money(due / 100)} due · ${number(usable.length)} free ${usable.length === 1 ? 'table' : 'tables'}`
            : '';

        const shown = state.tables.filter((t) => (!state.area || t.area_id === state.area) && (!el.openOnly.checked || t.session_id));
        const sections = list.filter(([id]) => !state.area || id === state.area).map(([id, name]) => {
            // Natural order by code (T-2 before T-10); the API keeps the legacy newest-first order.
            const tables = shown.filter((t) => t.area_id === id).sort((a, b) => a.code.localeCompare(b.code, undefined, { numeric: true }));
            if (!tables.length) return null;
            const section = fromTemplate('floor-area');
            const openHere = tables.filter((t) => t.session_id).length;
            fill(section, { name, meta: `${number(tables.length)} ${tables.length === 1 ? 'table' : 'tables'}${openHere ? ` · ${number(openHere)} open` : ''}` });
            section.querySelector('[data-floor-tables]').replaceChildren(...tables.map(tile));
            return section;
        }).filter(Boolean);
        el.body.replaceChildren(...sections);
        el.empty.hidden = state.tables.length > 0;
        el.noneOpen.hidden = !(state.tables.length && el.openOnly.checked && !shown.length);

        const url = new URLSearchParams();
        if (state.area) url.set('area', String(state.area));
        if (el.openOnly.checked) url.set('open', '1');
        window.history.replaceState(null, '', url.toString() ? `?${url}` : window.location.pathname);
    }

    function tile(table) {
        if (table.session_id) {
            const node = fromTemplate('floor-open');
            const drafts = Number(table.draft_orders) > 0;
            const due = Math.max(0, cents(table.sale_total || 0) - cents(table.sale_paid || 0));
            fill(node, {
                code: table.code,
                state: drafts ? 'Round to serve' : 'Open tab',
                total: table.sale_id ? `${money(due / 100)} due` : 'Nothing served yet',
                meta: [`Since ${hhmm(table.session_opened_at)}`, table.waiter_name].filter(Boolean).join(' · '),
            });
            node.href = `/tables/tabs/${table.session_id}`;
            node.classList.toggle('ub-table-tile--drafts', drafts);
            node.classList.toggle('ub-table-tile--open', !drafts);
            node.dataset.table = table.code;
            return node;
        }
        const node = fromTemplate('floor-free');
        const out = Number(table.active) !== 1 || table.status === 'out_of_service';
        const given = waitersOf(table).map((a) => a.full_name);
        fill(node, { code: table.code, state: out ? 'Out of service' : 'Free',
            meta: [table.capacity ? `${number(table.capacity)} seats` : 'Seats not set', given.join(', ')].filter(Boolean).join(' · ') });
        node.querySelector('.ub-table-tile__cta').hidden = out;
        node.disabled = out;
        node.classList.toggle('ub-table-tile--out', out);
        node.dataset.tableId = String(table.id);
        node.dataset.table = table.code;
        node.setAttribute('aria-label', `${table.code}, ${out ? 'out of service' : 'free'}${table.capacity ? `, ${table.capacity} seats` : ''}${out ? '' : '. Open a tab'}`);
        return node;
    }

    el.body.addEventListener('click', (event) => {
        const button = event.target.closest('[data-table-id]');
        if (!button || button.disabled) return;
        const table = state.tables.find((t) => t.id === Number(button.dataset.tableId));
        state.picked = table;
        el.text.textContent = `Table ${table.code} · ${table.area_name}${table.capacity ? ` · ${table.capacity} seats` : ''}`;
        // D-105: the picker offers the waiters (every active member when the organization has no waiter account yet).
        const people = state.waiters.length ? state.waiters : state.staff;
        el.waiter.replaceChildren(new Option('No waiter assigned', '0'), ...people.map((s) => new Option(s.full_name, String(s.id))));
        const given = waitersOf(table);
        if (given.length === 1 && people.some((s) => Number(s.id) === Number(given[0].user_id))) el.waiter.value = String(given[0].user_id);
        const self = root.dataset.selfAssign; // D-102: a waiter opens tabs for themself
        if (self && people.some((s) => String(s.id) === self)) el.waiter.value = self;
        alertBox.hidden = true;
        clearFieldErrors(el.form);
        el.dialog.showModal();
    });

    el.form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (state.saving || !state.picked) return;
        state.saving = true;
        el.submit.disabled = true;
        el.submit.setAttribute('aria-busy', 'true');
        alertBox.hidden = true;
        try {
            const response = await api('table-sessions', { method: 'POST', body: { table_id: state.picked.id, waiter_id: Number(el.waiter.value) } });
            window.location.assign(`/tables/tabs/${response.data.id}`);
        } catch (error) {
            if (error?.isSessionExpired) return;
            if (error.errors?.waiter_id) fieldError(el.waiter, [].concat(error.errors.waiter_id)[0]);
            else { alertText.textContent = error.message; alertBox.hidden = false; }
            load(); // the table may have been opened by someone else meanwhile
        } finally {
            state.saving = false;
            el.submit.disabled = false;
            el.submit.removeAttribute('aria-busy');
        }
    });

    el.areas.addEventListener('click', (event) => {
        const chip = event.target.closest('[data-area]');
        if (!chip) return;
        state.area = Number(chip.dataset.area);
        render();
    });
    el.openOnly.addEventListener('change', render);
    root.ownerDocument.querySelectorAll('[data-floor-refresh]').forEach((b) => b.addEventListener('click', load));
    // Other staff open and settle tabs too: refresh while the page is visible.
    window.setInterval(() => { if (document.visibilityState === 'visible' && !el.dialog.open) load(); }, 30000);
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') load(); });
    load();
}

// ================================================================== one tab
const tabRoot = document.querySelector('[data-ub-tab]');
if (tabRoot) initTab(tabRoot);

function initTab(root) {
    const id = Number(root.dataset.ubTab);
    const canDiscount = root.dataset.canDiscount === '1';
    const canManage = root.dataset.canManage === '1';
    // D-102: a waiter (no tables.serve) takes orders only: no cash session, payment panel or closing here.
    const canSettle = root.dataset.canSettle === '1';
    const q = (selector) => document.querySelector(selector);
    const el = {
        code: q('[data-tab-code]'), meta: q('[data-tab-meta]'), status: q('[data-tab-status]'), statusText: q('[data-tab-status-text]'),
        body: q('[data-tab-body]'), closed: q('[data-tab-closed]'), closedText: q('[data-tab-closed-text]'), closedReceipt: q('[data-tab-closed-receipt]'),
        error: q('[data-tab-error]'), panel: q('[data-tab-panel]'),
        drafts: q('[data-tab-drafts]'), draftsEmpty: q('[data-tab-drafts-empty]'), draftCount: q('[data-tab-draft-count]'),
        clear: q('[data-tab-clear]'), serve: q('[data-tab-serve]'),
        bill: q('[data-tab-bill]'), billEmpty: q('[data-tab-bill-empty]'), receipt: q('[data-tab-receipt]'), rounds: q('[data-tab-rounds]'),
        discountSection: q('[data-tab-discount-section]'), discount: q('[data-tab-discount]'),
        totals: q('[data-tab-totals]'), subtotal: q('[data-tab-subtotal]'), discountRow: q('[data-tab-discount-row]'),
        discountTotal: q('[data-tab-discount-total]'), total: q('[data-tab-total]'), paidRow: q('[data-tab-paid-row]'), paid: q('[data-tab-paid]'),
        due: q('[data-tab-due]'), settle: q('[data-tab-settle]'), pay: q('[data-tab-pay]'), closeOpen: q('[data-tab-close-open]'),
        offline: q('[data-pos-offline]'), offlineBadge: q('[data-pos-offline-badge]'),
        done: q('#tab-done'), voidDialog: q('#tab-void'), voidItem: q('[data-tab-void-item]'), voidText: q('[data-tab-void-text]'),
        freeTables: q('[data-tab-free-tables]'), otherTabs: q('[data-tab-other-tabs]'),
    };
    const alertBox = el.panel.querySelector('.ub-order__pay [data-ub-form-error]');
    const alertText = el.panel.querySelector('.ub-order__pay [data-ub-form-error-text]');
    const serveWord = canSettle ? 'Serve round' : 'Send order';
    const state = {
        tab: null, online: navigator.onLine, pending: 0, saving: false,
        clientId: null,          // one key per settlement attempt, kept across retries of the same payment
        discountDirty: false,    // a manager's discount is sent only when typed (U9: otherwise the stored one stays)
        lastSaleId: null,
    };

    const open = () => state.tab?.status === 'open';
    const drafts = () => state.tab?.draft_items || [];
    const sale = () => state.tab?.sale || null;

    const catalogue = createCatalogue({
        reserved: (product) => drafts().filter((d) => d.product_id === product.id).reduce((n, d) => n + Number(d.base_quantity), 0),
        onPick: (product, unit) => {
            if (!open() || !state.online) return;
            const announce = () => catalogue.announce(`${product.name} (${unit.name}) added to the round.`);
            // A product already in the round gets one more on its line (read when the write runs, so quick taps add up).
            write(() => {
                const line = drafts().find((d) => d.product_id === product.id && d.unit_id === unit.id);
                return line
                    ? api(`table-sessions/${id}/items/${line.id}`, { method: 'PUT', body: { quantity: Math.min(100000, Number(line.quantity) + 1) } })
                    : api(`table-sessions/${id}/items`, { method: 'POST', body: { product_id: product.id, unit_id: unit.id, quantity: 1, client_id: clientKey() } });
            }, announce);
        },
    });
    const noPanel = { render() {}, paid: () => 0, customer: () => null, payload: () => ({}), reset() {}, fields: {} };
    const panel = !canSettle ? noPanel : createPaymentPanel({
        due: () => figures().due,
        active: () => !!sale() && figures().due > 0,
        unpaidText: (rest, customer) => (customer
            ? `${money(rest / 100)} goes on ${customer.full_name}’s account (credit) and the tab closes.`
            : `${money(rest / 100)} stays open on this tab. To close it, take the rest or choose the customer who owes it.`),
        onChange: () => { state.clientId = null; hideAlert(); renderPay(); },
    });
    const cash = canSettle ? createCashSession({ onChange: () => renderPay() }) : { load() {} };

    // ------------------------------------------------------------ figures (preview)
    function figures() {
        const s = sale();
        if (!s) return { subtotal: 0, discount: 0, total: 0, paid: 0, due: 0 };
        const subtotal = cents(s.subtotal);
        let discount = cents(s.discount);
        if (canDiscount && el.discount && state.discountDirty) {
            const raw = el.discount.value.trim();
            discount = raw === '' ? 0 : cents(raw);
        }
        const total = subtotal - (Number.isFinite(discount) ? discount : 0);
        const paid = cents(s.amount_paid);
        return { subtotal, discount, total, paid, due: Math.max(0, total - paid) };
    }

    // ------------------------------------------------------------ load and render
    async function load() {
        el.error.hidden = true;
        try {
            const response = await api(`table-sessions/${id}`);
            render(response.data);
        } catch (error) {
            if (error?.isSessionExpired) return;
            if (!state.tab) { el.body.hidden = true; el.error.hidden = false; } else toast(error.message, { variant: 'danger' });
        }
    }

    function render(tab) {
        state.tab = tab;
        el.code.textContent = tab.table_code;
        document.title = `Table ${tab.table_code} · Umucyo Bar`;
        el.meta.textContent = [tab.area_name, `opened ${hhmm(tab.opened_at)}`, tab.waiter_name ? `waiter ${tab.waiter_name}` : 'no waiter assigned'].join(' · ');
        const isOpen = tab.status === 'open';
        el.status.className = `ub-badge ub-badge--${isOpen ? 'primary' : 'neutral'}`;
        el.statusText.textContent = isOpen ? 'Open tab' : 'Closed';
        el.closed.hidden = isOpen;
        el.body.hidden = !isOpen;
        document.querySelectorAll('[data-tab-manage]').forEach((b) => { b.hidden = !isOpen; });
        if (!isOpen) {
            el.closedText.textContent = `Closed${tab.closed_at ? ` at ${hhmm(tab.closed_at)}` : ''}. It cannot be changed any more.`;
            el.closedReceipt.hidden = !state.lastSaleId;
            if (state.lastSaleId) el.closedReceipt.href = `/sales/${state.lastSaleId}`;
        }

        // Draft round
        const list = drafts();
        el.drafts.replaceChildren(...list.map(draftNode));
        const count = list.reduce((n, d) => n + Number(d.quantity), 0);
        el.draftCount.textContent = String(count);
        el.draftsEmpty.hidden = list.length > 0;
        el.clear.disabled = list.length === 0;

        // Bill
        const s = sale();
        if (s) state.lastSaleId = s.id;
        el.bill.replaceChildren(...(s?.items || []).map(servedNode));
        el.billEmpty.hidden = !!s?.items?.length;
        el.receipt.textContent = s ? `· ${s.receipt_no}` : '';
        const served = (tab.orders || []).filter((o) => o.state === 'served').length;
        el.rounds.textContent = served ? `${number(served)} ${served === 1 ? 'round' : 'rounds'} served` : '';
        if (el.discountSection) {
            el.discountSection.hidden = !s;
            if (s && !state.discountDirty) el.discount.value = Number(s.discount) ? String(Number(s.discount)) : '';
        }
        el.totals.hidden = !s;
        if (canSettle) {
            el.settle.hidden = !s || !s.items.length;
            // Closing is for a tab with nothing to pay: nothing served, or every line voided and nothing paid.
            const empty = !s || (!s.items.length && !Number(s.amount_paid));
            el.closeOpen.hidden = !empty || list.length > 0;
        }
        renderTotals();
        catalogue.render();
    }

    function renderTotals() {
        const f = figures();
        el.subtotal.textContent = money(f.subtotal / 100);
        el.discountRow.hidden = !f.discount;
        el.discountTotal.textContent = Number.isFinite(f.discount) ? `− ${money(f.discount / 100)}` : 'Not a valid amount';
        el.total.textContent = money(f.total / 100);
        el.paidRow.hidden = !f.paid;
        el.paid.textContent = money(f.paid / 100);
        el.due.textContent = money(f.due / 100);
        panel.render();
        renderPay();
    }

    function draftNode(item) {
        const node = fromTemplate('tab-draft');
        const label = `${item.product_name} (${item.unit_name})`;
        fill(node, {
            name: label,
            meta: `${money(item.unit_price_snapshot)} · ${item.unit_name}`,
            total: money((cents(item.unit_price_snapshot) * Number(item.quantity)) / 100),
            dec: `Decrease ${label}`, inc: `Increase ${label}`, remove: `Remove ${label} from the round`,
        });
        const input = node.querySelector('[data-tab-qty]');
        input.id = uid('tab-qty');
        input.value = String(item.quantity);
        const qtyLabel = node.querySelector('[data-tab-qty-label]');
        qtyLabel.htmlFor = input.id;
        qtyLabel.textContent = `Quantity of ${label}`;
        node.dataset.item = String(item.id);
        return node;
    }

    function servedNode(item) {
        const node = fromTemplate('tab-served');
        const label = `${item.product_name} (${item.unit_name})`;
        fill(node, {
            name: label,
            meta: `${number(item.quantity)} × ${money(item.unit_price)}`,
            total: money(item.subtotal),
            void: label,
        });
        node.dataset.item = String(item.id);
        return node;
    }

    function renderPay() {
        const busy = state.pending > 0 || state.saving;
        const usable = open() && state.online;
        el.serve.disabled = !(usable && drafts().length && !busy);
        const count = drafts().reduce((n, d) => n + Number(d.quantity), 0);
        el.serve.querySelector('span').textContent = count ? `${serveWord} · ${number(count)} ${count === 1 ? 'item' : 'items'}` : serveWord;
        el.clear.disabled = !(usable && drafts().length && !busy);
        if (!canSettle) return;

        const f = figures();
        const paying = panel.paid();
        const customer = panel.customer();
        el.pay.disabled = !(usable && sale() && f.due > 0 && !busy && (paying > 0 || customer));
        let label = 'Record payment';
        if (state.saving) label = 'Saving…';
        else if (sale() && f.due > 0) {
            if (paying >= f.due) label = `Settle ${money(f.due / 100)}`;
            else if (customer) label = paying ? `Pay ${money(paying / 100)}, rest on credit` : `Put ${money(f.due / 100)} on credit`;
            else if (paying > 0) label = `Record payment ${money(paying / 100)}`;
        }
        el.pay.querySelector('span').textContent = label;
    }

    // ------------------------------------------------------------ writes (one at a time, in order)
    let chain = Promise.resolve();
    function write(request, after = () => {}) {
        state.pending += 1;
        renderPay();
        chain = chain.then(async () => {
            try {
                const response = await request();
                render(response.data);
                after(response);
            } catch (error) {
                if (error?.isSessionExpired) return;
                toast(firstMessage(error), { variant: 'danger' });
                load();
            } finally {
                state.pending -= 1;
                renderPay();
            }
        });
        return chain;
    }

    const firstMessage = (error) => Object.values(error?.errors || {}).flat()[0] || error.message;

    el.drafts.addEventListener('click', (event) => {
        const line = event.target.closest('.ub-order-line');
        if (!line || !open()) return;
        const item = drafts().find((d) => d.id === Number(line.dataset.item));
        const step = event.target.closest('[data-tab-step]');
        if (step) {
            const next = Number(item.quantity) + Number(step.dataset.tabStep);
            const focus = () => el.drafts.querySelector(`[data-item="${item.id}"] [data-tab-step="${step.dataset.tabStep}"]`)?.focus();
            write(() => (next < 1
                ? api(`table-sessions/${id}/items/${item.id}`, { method: 'DELETE' })
                : api(`table-sessions/${id}/items/${item.id}`, { method: 'PUT', body: { quantity: next } })), focus);
            return;
        }
        if (event.target.closest('[data-tab-remove]')) {
            write(() => api(`table-sessions/${id}/items/${item.id}`, { method: 'DELETE' }),
                () => (el.drafts.querySelector('[data-tab-remove]') || q('[data-pos-search]')).focus());
        }
    });
    el.drafts.addEventListener('change', (event) => {
        const input = event.target.closest('[data-tab-qty]');
        if (!input) return;
        const itemId = Number(input.closest('.ub-order-line').dataset.item);
        const value = Number(input.value);
        if (!Number.isInteger(value) || value < 1 || value > 100000) { load(); return; }
        write(() => api(`table-sessions/${id}/items/${itemId}`, { method: 'PUT', body: { quantity: value } }));
    });
    el.clear.addEventListener('click', () => {
        write(() => api(`table-sessions/${id}/items`, { method: 'DELETE' }), () => catalogue.focusSearch());
    });
    el.serve.addEventListener('click', () => {
        if (el.serve.disabled) return;
        write(() => api(`table-sessions/${id}/serve`, { method: 'POST' }), (response) => {
            toast(canSettle
                ? `Round served: ${number(response.served)} ${response.served === 1 ? 'line' : 'lines'} billed on ${response.receipt_no}.`
                : `Order sent: ${number(response.served)} ${response.served === 1 ? 'line' : 'lines'} on the bill of table ${state.tab?.table_code}.`, { variant: 'success' });
            catalogue.load(); // stock was taken
        });
    });

    // ------------------------------------------------------------ settle
    el.discount?.addEventListener('input', () => { state.discountDirty = true; state.clientId = null; hideAlert(); renderTotals(); });

    function hideAlert() {
        alertBox.hidden = true;
        clearFieldErrors(el.panel);
    }
    function showAlert(message) {
        alertText.textContent = message;
        alertBox.hidden = false;
        alertBox.scrollIntoView({ block: 'nearest' });
    }

    el.pay?.addEventListener('click', async () => {
        if (state.saving || el.pay.disabled) return;
        state.clientId ??= clientKey(); // kept for retries of this exact payment
        state.saving = true;
        el.pay.setAttribute('aria-busy', 'true');
        hideAlert();
        renderPay();
        const body = { client_id: state.clientId, ...panel.payload() };
        if (canDiscount && state.discountDirty) body.discount = el.discount.value.trim().replace(/,/g, '');
        try {
            const response = await api(`table-sessions/${id}/settle`, { method: 'POST', body });
            settled(response);
        } catch (error) {
            if (error?.name === 'AbortError' || error?.isSessionExpired) return;
            if (error.status === 409) {
                // Already recorded (a retry after a lost answer): show the tab as saved, never pay twice.
                toast('This payment was already recorded.', { variant: 'info' });
                state.clientId = null;
                panel.reset();
                state.discountDirty = false;
                await load();
                return;
            }
            if (error.isValidation) showErrors(error);
            else showAlert(error.message);
            if (error.errors?.cash_session) cash.load();
        } finally {
            state.saving = false;
            el.pay.removeAttribute('aria-busy');
            renderPay();
        }
    });

    function showErrors(error) {
        const messages = [];
        Object.entries(error.errors || {}).forEach(([key, list]) => {
            const message = [].concat(list)[0];
            const target = { discount: el.discount, ...panel.fields }[key];
            if (target && !target.closest('[hidden]')) { fieldError(target, message); return; }
            messages.push(message);
        });
        showAlert(messages[0] || error.message);
    }

    function settled(response) {
        const s = response.settlement;
        state.lastSaleId = s.sale_id;
        state.clientId = null;
        state.discountDirty = false;
        panel.reset();
        render(response.data);
        const set = (key, value) => { el.done.querySelector(`[data-tab-done="${key}"]`).textContent = value; };
        set('receipt_no', s.receipt_no);
        set('total', money(s.total));
        set('paid', money(s.paid));
        set('credit', money(s.credit));
        set('outstanding', money(s.outstanding));
        el.done.querySelectorAll('[data-tab-done-credit]').forEach((n) => { n.hidden = !(Number(s.credit) > 0); });
        el.done.querySelectorAll('[data-tab-done-open]').forEach((n) => { n.hidden = s.closed; });
        el.done.querySelector('[data-tab-done-text]').textContent = s.closed
            ? 'The bill is settled and the table is free.'
            : `${money(s.outstanding)} is still due on this tab.`;
        el.done.querySelector('#tab-done-title').textContent = s.closed ? 'Bill settled' : 'Payment recorded';
        el.done.querySelector('[data-tab-done-print]').href = `/sales/${s.sale_id}/receipt?print=1`;
        el.done.querySelector('[data-tab-done-floor]').hidden = !s.closed;
        el.done.querySelector('[data-tab-done-stay]').hidden = s.closed;
        el.done.showModal();
    }

    // ------------------------------------------------------------ close, void, transfer, merge (api-form "event" mode)
    document.querySelectorAll('[data-tab-form]').forEach((form) => form.addEventListener('ub:api-success', (event) => {
        form.closest('dialog')?.close();
        form.reset();
        const data = event.detail?.data;
        if (data) render(data);
        const messages = { 'tab-close': 'Tab closed. The table is free.', 'tab-void': 'Item voided and its stock returned.', 'tab-transfer': `Tab moved to table ${data?.table_code}.`, 'tab-merge': 'Tabs merged.',
            'tab-waiter': data?.waiter_name ? `${data.waiter_name} now serves this tab.` : 'This tab has no waiter now.' };
        toast(messages[form.closest('dialog')?.id] || 'Saved.', { variant: 'success' });
        if (form.closest('dialog')?.id === 'tab-void') catalogue.load();
    }));

    el.bill.addEventListener('click', (event) => {
        const button = event.target.closest('[data-tab-void]');
        if (!button || !canManage) return;
        const item = sale()?.items.find((i) => i.id === Number(button.closest('[data-item]').dataset.item));
        if (!item) return;
        el.voidItem.value = String(item.id);
        el.voidText.textContent = `${item.product_name} (${item.unit_name}): ${number(item.quantity)} × ${money(item.unit_price)} = ${money(item.subtotal)}`;
        el.voidDialog.showModal();
    });

    document.querySelector('[data-ub-open="tab-transfer"]')?.addEventListener('click', async () => {
        el.freeTables.replaceChildren(new Option('Loading…', ''));
        try {
            const response = await api('tables');
            const free = response.data.filter((t) => !t.session_id && Number(t.active) === 1 && t.status !== 'out_of_service');
            el.freeTables.replaceChildren(new Option(free.length ? 'Choose a table' : 'No free table', ''),
                ...free.map((t) => new Option(`${t.code} · ${t.area_name}`, String(t.id))));
        } catch (error) {
            el.freeTables.replaceChildren(new Option('Tables could not be loaded', ''));
        }
    });
    // D-105: the waiters (role `waiter`), else every active member, for the change-waiter dialog.
    document.querySelector('[data-ub-open="tab-waiter"]')?.addEventListener('click', async () => {
        const select = document.querySelector('[data-tab-waiters]');
        select.replaceChildren(new Option('Loading…', ''));
        try {
            const response = await api('tables');
            const people = (response.waiters || []).length ? response.waiters : (response.staff || []);
            select.replaceChildren(new Option('No waiter', '0'), ...people.map((p) => new Option(p.full_name, String(p.id))));
            select.value = String(state.tab?.assigned_waiter_id ?? 0);
        } catch (error) {
            select.replaceChildren(new Option('Waiters could not be loaded', ''));
        }
    });
    document.querySelector('[data-ub-open="tab-merge"]')?.addEventListener('click', async () => {
        el.otherTabs.replaceChildren(new Option('Loading…', ''));
        try {
            const response = await api('table-sessions');
            const others = response.data.filter((t) => t.session_id !== id);
            el.otherTabs.replaceChildren(new Option(others.length ? 'Choose a tab' : 'No other open tab', ''),
                ...others.map((t) => new Option(`${t.table_code} · ${t.area_name}${t.balance !== null ? ` · ${money(t.balance)} due` : ''}`, String(t.session_id))));
        } catch (error) {
            el.otherTabs.replaceChildren(new Option('Tabs could not be loaded', ''));
        }
    });

    // ------------------------------------------------------------ connection and start
    function renderConnection() {
        el.offline.hidden = state.online;
        el.offlineBadge.hidden = state.online;
        renderPay();
    }
    window.addEventListener('online', () => { state.online = true; renderConnection(); load(); cash.load(); });
    window.addEventListener('offline', () => { state.online = false; renderConnection(); });
    document.querySelectorAll('[data-tab-refresh], [data-pos-refresh]').forEach((b) => b.addEventListener('click', () => { load(); catalogue.load(); cash.load(); }));
    el.done.addEventListener('close', () => catalogue.focusSearch());

    renderConnection();
    load();
    cash.load();
    catalogue.load();
}
