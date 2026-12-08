// F2a point of sale (D-067/D-068). Online only until F7 (checkout pauses offline, the order is kept).
// The server decides prices, stock, discounts, credit and totals: this script sends ids, quantities,
// payments, discount and customer, exactly like the legacy POS form, and shows what the server saved.
// The catalogue, payment panel and cash session are shared with the table tab (F2b, lib/*).
import { api } from '../api';
import { money, number, cents } from '../lib/format';
import { fromTemplate, fill, uid, clientKey, fieldError, clearFieldErrors } from '../lib/dom';
import { createCatalogue } from '../lib/catalogue';
import { createPaymentPanel } from '../lib/payment-panel';
import { createCashSession } from '../lib/cash-session';

const root = document.querySelector('[data-ub-pos]');
if (root) init(root);

function init(root) {
    const q = (selector) => document.querySelector(selector);
    const canDiscount = root.dataset.canDiscount === '1';
    const el = {
        lines: q('[data-pos-lines]'), empty: q('[data-pos-empty]'), clear: q('[data-pos-clear]'), countBadge: q('[data-pos-count-badge]'),
        items: q('[data-pos-items]'), subtotal: q('[data-pos-subtotal]'), total: q('[data-pos-total]'),
        discount: q('[data-pos-discount]'), discountRow: q('[data-pos-discount-row]'), discountTotal: q('[data-pos-discount-total]'),
        charge: q('[data-pos-charge]'), order: q('[data-pos-order]'),
        offline: q('[data-pos-offline]'), offlineBadge: q('[data-pos-offline-badge]'),
        done: q('#pos-done'),
    };
    const alertBox = el.order.querySelector('[data-ub-form-error]');
    const alertText = el.order.querySelector('[data-ub-form-error-text]');

    const state = {
        lines: [],              // { product, unit, qty }
        online: navigator.onLine, saving: false,
        clientId: null,         // one key per checkout attempt; a changed order gets a new key
    };

    const reserved = (product) => state.lines.filter((l) => l.product.id === product.id).reduce((n, l) => n + l.qty * l.unit.factor, 0);
    const catalogue = createCatalogue({
        reserved,
        onPick: add,
        onLoaded: () => {
            // Keep the order's product data in step with the fresh catalogue (prices, stock).
            state.lines.forEach((line) => {
                const product = catalogue.find(line.product.id);
                const unit = product?.units.find((u) => u.id === line.unit.id);
                if (product && unit) { line.product = product; line.unit = unit; }
            });
            renderOrder();
        },
    });
    const panel = createPaymentPanel({
        due: () => totals().total,
        active: () => state.lines.length > 0,
        unpaidText: (rest, customer) => (customer
            ? `${money(rest / 100)} goes on ${customer.full_name}’s account (credit).`
            : `${money(rest / 100)} is not paid. Choose the customer who owes it, or add a payment.`),
        onChange: () => { state.clientId = null; hideAlert(); renderCharge(); },
    });
    const cash = createCashSession({ onChange: () => renderCharge() });

    // ------------------------------------------------------------ order
    function changed() {
        state.clientId = null; // a different order is a different checkout attempt
        hideAlert();
        renderOrder();
        catalogue.render();
    }

    function add(product, unit) {
        const line = state.lines.find((l) => l.product.id === product.id && l.unit.id === unit.id);
        if (line) line.qty = Math.min(100000, line.qty + 1);
        else state.lines.push({ product, unit, qty: 1 });
        changed();
        catalogue.announce(`${product.name} (${unit.name}) added. ${state.lines.reduce((n, l) => n + l.qty, 0)} items in the order.`);
    }

    function totals() {
        const subtotal = state.lines.reduce((sum, l) => sum + cents(l.unit.price) * l.qty, 0);
        const raw = canDiscount && el.discount ? el.discount.value.trim() : '';
        const discount = raw === '' ? 0 : cents(raw);
        const total = subtotal - (Number.isFinite(discount) ? discount : 0);
        return { subtotal, discount, total };
    }

    function renderOrder() {
        el.lines.replaceChildren(...state.lines.map(lineNode));
        const count = state.lines.reduce((n, l) => n + l.qty, 0);
        el.empty.hidden = state.lines.length > 0;
        el.clear.disabled = state.lines.length === 0;
        el.countBadge.textContent = String(count);
        el.items.textContent = number(count);

        const t = totals();
        el.subtotal.textContent = money(t.subtotal / 100);
        if (el.discountRow) {
            el.discountRow.hidden = !t.discount;
            el.discountTotal.textContent = Number.isFinite(t.discount) ? `− ${money(t.discount / 100)}` : 'Not a valid amount';
        }
        el.total.textContent = money(t.total / 100);
        panel.render();
        renderCharge();
    }

    function lineNode(line, index) {
        const node = fromTemplate('pos-line');
        const label = `${line.product.name} (${line.unit.name})`;
        const short = line.product.stock < line.qty * line.unit.factor || catalogue.available(line.product) < 0;
        fill(node, {
            name: label,
            meta: `${money(line.unit.price)} · ${line.unit.name}${short ? ' · more than in stock' : ''}`,
            total: money((cents(line.unit.price) * line.qty) / 100),
            dec: `Decrease ${label}`, inc: `Increase ${label}`, remove: `Remove ${label}`,
        });
        if (short) node.querySelector('[data-field="meta"]').classList.add('ub-text-warning');
        const input = node.querySelector('[data-pos-qty]');
        input.id = uid('pos-qty');
        input.value = String(line.qty);
        const qtyLabel = node.querySelector('[data-pos-qty-label]');
        qtyLabel.htmlFor = input.id;
        qtyLabel.textContent = `Quantity of ${label}`;
        node.dataset.index = String(index);
        return node;
    }

    el.lines.addEventListener('click', (event) => {
        const item = event.target.closest('.ub-order-line');
        if (!item) return;
        const line = state.lines[Number(item.dataset.index)];
        const step = event.target.closest('[data-pos-step]');
        if (step) {
            const next = line.qty + Number(step.dataset.posStep);
            if (next < 1) state.lines.splice(Number(item.dataset.index), 1);
            else line.qty = Math.min(100000, next);
            const focusIndex = item.dataset.index;
            changed();
            el.lines.querySelector(`[data-index="${focusIndex}"] [data-pos-step="${step.dataset.posStep}"]`)?.focus();
            return;
        }
        if (event.target.closest('[data-pos-remove]')) {
            state.lines.splice(Number(item.dataset.index), 1);
            changed();
            (el.lines.querySelector('[data-pos-remove]') || q('[data-pos-search]')).focus();
        }
    });
    el.lines.addEventListener('change', (event) => {
        const input = event.target.closest('[data-pos-qty]');
        if (!input) return;
        const line = state.lines[Number(input.closest('.ub-order-line').dataset.index)];
        const value = Number(input.value);
        line.qty = Number.isInteger(value) && value >= 1 ? Math.min(100000, value) : line.qty;
        changed();
    });

    el.clear.addEventListener('click', () => {
        resetOrder(); // lines, payments, discount and the debtor
        catalogue.focusSearch();
    });
    el.discount?.addEventListener('input', () => { state.clientId = null; hideAlert(); renderOrder(); });

    function renderCharge() {
        const ready = state.lines.length > 0 && state.online && !!cash.current() && !state.saving;
        el.charge.disabled = !ready;
        el.charge.querySelector('span').textContent = state.saving ? 'Saving…' : (state.lines.length ? `Charge ${money(totals().total / 100)}` : 'Charge');
    }

    // ------------------------------------------------------------ connection
    function renderConnection() {
        el.offline.hidden = state.online;
        el.offlineBadge.hidden = state.online;
        renderCharge();
    }
    window.addEventListener('online', () => { state.online = true; renderConnection(); cash.load(); });
    window.addEventListener('offline', () => { state.online = false; renderConnection(); });

    // ------------------------------------------------------------ checkout
    function hideAlert() {
        if (alertBox) alertBox.hidden = true;
        clearFieldErrors(el.order);
    }

    function showAlert(message) {
        alertText.textContent = message;
        alertBox.hidden = false;
        alertBox.scrollIntoView({ block: 'nearest' });
    }

    function body() {
        return {
            client_id: state.clientId,
            items: state.lines.map((l) => ({ product_id: l.product.id, unit_id: l.unit.id, quantity: l.qty })),
            discount: canDiscount && el.discount ? el.discount.value.trim().replace(/,/g, '') : '',
            ...panel.payload(),
        };
    }

    el.charge.addEventListener('click', async () => {
        if (state.saving || el.charge.disabled) return;
        state.clientId ??= clientKey(); // kept for retries of this exact order
        state.saving = true;
        el.charge.setAttribute('aria-busy', 'true');
        hideAlert();
        renderCharge();
        try {
            const response = await api('sales', { method: 'POST', body: body() });
            finish(response.data);
        } catch (error) {
            if (error?.name === 'AbortError') return;
            if (error.status === 409 && error.body?.sale_id) {
                // Already saved (a retry after a lost answer): show that sale, never a second one.
                const saved = await api(`sales/${error.body.sale_id}`).catch(() => null);
                if (saved) { finish(saved.data); return; }
            }
            if (error.isValidation) showErrors(error);
            else if (!error.isSessionExpired) showAlert(error.message);
            if (error.errors?.cash_session) cash.load();
        } finally {
            state.saving = false;
            el.charge.removeAttribute('aria-busy');
            renderCharge();
        }
    });

    function showErrors(error) {
        const messages = [];
        Object.entries(error.errors || {}).forEach(([key, list]) => {
            const message = [].concat(list)[0];
            const line = key.match(/^items\.(\d+)\./);
            if (line) {
                const input = el.lines.querySelector(`[data-index="${line[1]}"] [data-pos-qty]`);
                if (input) { fieldError(input, message); return; }
            }
            const target = { discount: el.discount, ...panel.fields }[key];
            if (target && !target.closest('[hidden]')) { fieldError(target, message); return; }
            messages.push(message);
        });
        showAlert(messages[0] || error.message);
    }

    function finish(sale) {
        const set = (key, value) => { el.done.querySelector(`[data-pos-done="${key}"]`).textContent = value; };
        set('receipt_no', sale.receipt_no);
        set('total_amount', money(sale.total_amount));
        set('amount_paid', money(sale.amount_paid));
        set('credit_amount', money(sale.credit_amount));
        el.done.querySelectorAll('[data-pos-done-credit]').forEach((n) => { n.hidden = !(Number(sale.credit_amount) > 0); });
        el.done.querySelector('[data-pos-done-print]').href = `/sales/${sale.id}/receipt?print=1`;
        resetOrder();
        el.done.showModal();
        catalogue.load(); // fresh stock figures for the next sale
    }

    function resetOrder() {
        state.lines = [];
        state.clientId = null;
        if (el.discount) el.discount.value = '';
        panel.reset();
        changed();
    }
    el.done.addEventListener('close', () => catalogue.focusSearch());

    document.querySelectorAll('[data-pos-refresh]').forEach((button) => button.addEventListener('click', () => { catalogue.load(); cash.load(); }));

    // ------------------------------------------------------------ start
    renderConnection();
    renderOrder();
    cash.load();
    catalogue.load();
}
