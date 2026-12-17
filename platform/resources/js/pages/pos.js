// F2a point of sale (D-067/D-068). Without a connection (F7, D-132) a sale paid in full by cash or Mobile
// Money is saved on the device and sent later with the same key (offline/index.js).
// The server decides prices, stock, discounts, credit and totals: this script sends ids, quantities,
// payments, discount and customer, exactly like the legacy POS form, and shows what the server saved.
// The catalogue, payment panel and cash session are shared with the table tab (F2b, lib/*).
import { api, ApiError } from '../api';
import { money, number, cents } from '../lib/format';
import { fromTemplate, fill, uid, clientKey, fieldError, clearFieldErrors } from '../lib/dom';
import { createCatalogue } from '../lib/catalogue';
import { createPaymentPanel } from '../lib/payment-panel';
import { createCashSession } from '../lib/cash-session';
import { isOnline, save } from '../offline';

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
        done: q('#pos-done'), kept: q('#pos-kept'),
    };
    const alertBox = el.order.querySelector('[data-ub-form-error]');
    const alertText = el.order.querySelector('[data-ub-form-error-text]');

    const state = {
        lines: [],              // { product, unit, qty }
        online: isOnline(), saving: false,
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
            restoreDraft();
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
        saveDraft();
    }

    // The lines survive a reload and signing in again (this tab only; payments are typed again).
    const DRAFT = 'ub-pos-order';
    let restored = false;
    function saveDraft() {
        if (state.lines.length) sessionStorage.setItem(DRAFT, JSON.stringify(state.lines.map((l) => [l.product.id, l.unit.id, l.qty])));
        else sessionStorage.removeItem(DRAFT);
    }
    function restoreDraft() {
        if (restored) return;
        restored = true;
        if (state.lines.length) return;
        (JSON.parse(sessionStorage.getItem(DRAFT) || '[]')).forEach(([productId, unitId, qty]) => {
            const product = catalogue.find(productId);
            const unit = product?.units.find((u) => u.id === unitId);
            if (unit) state.lines.push({ product, unit, qty });
        });
        if (state.lines.length) changed();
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
        const ready = state.lines.length > 0 && !!cash.current() && !state.saving;
        el.charge.disabled = !ready;
        el.charge.querySelector('span').textContent = state.saving ? 'Saving…' : (state.lines.length ? `${state.online ? 'Charge' : 'Save on this device ·'} ${money(totals().total / 100)}` : 'Charge');
    }

    // ------------------------------------------------------------ connection
    function renderConnection() {
        el.offline.hidden = state.online;
        el.offlineBadge.hidden = state.online;
        renderCharge();
    }
    document.addEventListener('ub:offline-change', () => {
        state.online = isOnline();
        renderConnection();
        if (state.online) { cash.load(); catalogue.load(); }
    });
    document.addEventListener('ub:offline-sent', () => { catalogue.load(); cash.load(); });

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

    // ------------------------------------------------------------ without a connection
    /** Why this order cannot wait on the device, or null. The server checks everything again later. */
    function notOffline(order) {
        const t = totals();
        const paid = order.payments.reduce((sum, p) => sum + cents(p.amount), 0);
        if (order.payments.some((p) => !['cash', 'mobile_money'].includes(p.method) && cents(p.amount) > 0)) return 'Card and bank payments need the connection. Take cash or Mobile Money.';
        if (!Number.isFinite(t.discount) || t.discount < 0 || t.total <= 0) return 'Check the discount.';
        if (!Number.isFinite(paid) || paid < t.total) return 'Take the full amount. Selling on credit needs the connection.';
        if (paid > t.total) return 'The payments are more than the total. Correct the amounts.';
        const short = state.lines.find((l) => catalogue.available(l.product) < 0);
        return short ? `Not enough ${short.product.name} in stock on this device.` : null;
    }

    async function saveHere(order) {
        const stock = new Map();
        state.lines.forEach((l) => stock.set(l.product.id, (stock.get(l.product.id) || 0) + l.qty * l.unit.factor));
        const total = money(totals().total / 100);
        await save({
            type: 'pos_sale', clientId: state.clientId, title: `Sale · ${total}`,
            summary: state.lines.map((l) => `${l.qty} × ${l.product.name} (${l.unit.name})`).join(', '), stock: [...stock],
            payload: {
                items: order.items, customer_id: 0, discount: Number(order.discount || 0),
                payments: order.payments.map((p) => ({ ...p, amount: Number(p.amount) })),
            },
        });
        el.kept.querySelector('[data-pos-kept="total"]').textContent = total;
        resetOrder();
        el.kept.showModal();
        catalogue.load();
    }

    el.charge.addEventListener('click', async () => {
        if (state.saving || el.charge.disabled) return;
        state.clientId ??= clientKey(); // kept for retries of this exact order
        state.saving = true;
        el.charge.setAttribute('aria-busy', 'true');
        hideAlert();
        renderCharge();
        try {
            const order = body();
            let sale = null;
            if (state.online) {
                try { sale = (await api('sales', { method: 'POST', body: order, timeout: 10000 })).data; } catch (error) {
                    // No answer: the server may or may not have it. The exact order waits under the same key,
                    // so it is recorded once either way.
                    if (!error.isNetwork) throw error;
                    if (notOffline(order)) {
                        sessionStorage.removeItem(DRAFT);
                        showAlert('The connection was lost, so it is not known whether this sale was saved. Do not change the order: press the button again when the connection is back. It is never recorded twice.');
                        return;
                    }
                }
            } else if (notOffline(order)) {
                showAlert(notOffline(order));
                return;
            }
            if (sale) finish(sale); else await saveHere(order);
        } catch (error) {
            if (error?.name === 'AbortError') return;
            if (!(error instanceof ApiError)) { showAlert('This sale could not be saved on this device. Keep the order open and try again.'); return; }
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
    [el.done, el.kept].forEach((dialog) => dialog.addEventListener('close', () => catalogue.focusSearch()));

    document.querySelectorAll('[data-pos-refresh]').forEach((button) => button.addEventListener('click', () => { catalogue.load(); cash.load(); }));

    // ------------------------------------------------------------ start
    renderConnection();
    renderOrder();
    cash.load();
    catalogue.load();
}
