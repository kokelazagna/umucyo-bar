// F2a point of sale (D-067/D-068). Online only until F7 (checkout pauses offline, the order is kept).
// The server decides prices, stock, discounts, credit and totals: this script sends ids, quantities,
// payments, discount and customer, exactly like the legacy POS form, and shows what the server saved.
import { api } from '../api';
import { toast } from '../ui/toast';
import { money, number, cents } from '../lib/format';
import { fromTemplate, fill, uid, clientKey, debounce, fieldError, clearFieldErrors } from '../lib/dom';

const CATALOGUE_PAGES = 10; // 10 × 100 = the legacy POS limit of 1,000 products (B10, G9)

const root = document.querySelector('[data-ub-pos]');
if (root) init(root);

function init(root) {
    const q = (selector) => document.querySelector(selector);
    const canDiscount = root.dataset.canDiscount === '1';
    const el = {
        tiles: q('[data-pos-tiles]'), chips: q('[data-pos-categories]'), count: q('[data-pos-count]'),
        search: q('[data-pos-search]'), searchForm: q('[data-pos-search-form]'),
        noResults: q('[data-pos-no-results]'), noProducts: q('[data-pos-no-products]'), loadError: q('[data-pos-load-error]'),
        lines: q('[data-pos-lines]'), empty: q('[data-pos-empty]'), clear: q('[data-pos-clear]'), countBadge: q('[data-pos-count-badge]'),
        items: q('[data-pos-items]'), subtotal: q('[data-pos-subtotal]'), total: q('[data-pos-total]'),
        discount: q('[data-pos-discount]'), discountRow: q('[data-pos-discount-row]'), discountTotal: q('[data-pos-discount-total]'),
        payments: q('[data-pos-payments]'), addPayment: q('[data-pos-add-payment]'), balance: q('[data-pos-balance]'),
        overrideBox: q('[data-pos-override-box]'), override: q('[data-pos-override]'),
        charge: q('[data-pos-charge]'), order: q('[data-pos-order]'),
        sessionBadge: q('[data-pos-session-badge]'), sessionText: q('[data-pos-session-text]'), noSession: q('[data-pos-no-session]'),
        offline: q('[data-pos-offline]'), offlineBadge: q('[data-pos-offline-badge]'),
        customerBox: q('[data-pos-customer]'), customerQ: q('[data-pos-customer-q]'), customerResults: q('[data-pos-customer-results]'),
        picked: q('[data-pos-customer-picked]'),
        unitsDialog: q('#pos-units'), units: q('[data-pos-units]'), unitsProduct: q('[data-pos-units-product]'),
        openForm: q('#pos-open-session-form'), opening: q('#pos-opening'), openDialog: q('#pos-open-session'),
        done: q('#pos-done'),
    };
    const alertBox = el.order.querySelector('[data-ub-form-error]');
    const alertText = el.order.querySelector('[data-ub-form-error-text]');

    const state = {
        products: [], category: 0, query: '',
        lines: [],              // { product, unit, qty }
        customer: null,         // only used when the payments leave an unpaid amount (debt)
        session: undefined,     // undefined = unknown, null = none open, object = open
        online: navigator.onLine, saving: false,
        clientId: null,         // one key per checkout attempt; a changed order gets a new key
    };

    // ------------------------------------------------------------ catalogue
    async function loadCatalogue() {
        el.loadError.hidden = true;
        el.tiles.setAttribute('aria-busy', 'true');
        try {
            const all = [];
            for (let page = 1, last = 1; page <= last && page <= CATALOGUE_PAGES; page += 1) {
                const response = await api('pos/products', { query: { per_page: 100, page } });
                all.push(...response.data);
                last = response.meta.last_page;
            }
            state.products = all;
            // Keep the order's product data in step with the fresh catalogue (prices, stock).
            state.lines.forEach((line) => {
                const product = all.find((p) => p.id === line.product.id);
                const unit = product?.units.find((u) => u.id === line.unit.id);
                if (product && unit) { line.product = product; line.unit = unit; }
            });
            renderChips();
            renderTiles();
            renderOrder();
        } catch (error) {
            if (error?.isSessionExpired) return;
            el.tiles.replaceChildren();
            el.loadError.hidden = false;
        } finally {
            el.tiles.removeAttribute('aria-busy');
        }
    }

    function renderChips() {
        const counts = new Map();
        state.products.forEach((p) => counts.set(p.category.id, { name: p.category.name, n: (counts.get(p.category.id)?.n || 0) + 1 }));
        const chip = (id, label, n) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'ub-chip';
            button.dataset.category = String(id);
            button.setAttribute('aria-pressed', String(state.category === id));
            const text = document.createElement('span');
            text.textContent = label;
            const count = document.createElement('span');
            count.className = 'ub-chip__count ub-num';
            count.textContent = String(n);
            button.append(text, count);
            return button;
        };
        const sorted = [...counts.entries()].sort((a, b) => a[1].name.localeCompare(b[1].name));
        el.chips.replaceChildren(chip(0, 'All', state.products.length), ...sorted.map(([id, c]) => chip(id, c.name, c.n)));
        el.chips.hidden = state.products.length === 0;
    }

    function matches(product) {
        if (state.category && product.category.id !== state.category) return false;
        const query = state.query.trim().toLowerCase();
        if (!query) return true;
        return [product.name, product.code, product.brand].some((v) => (v || '').toLowerCase().includes(query))
            || (product.barcode || '') === state.query.trim();
    }

    function available(product) {
        return product.stock - state.lines.filter((l) => l.product.id === product.id).reduce((n, l) => n + l.qty * l.unit.factor, 0);
    }

    function renderTiles() {
        const list = state.products.filter(matches);
        el.tiles.replaceChildren(...list.map(tile));
        el.noProducts.hidden = state.products.length > 0;
        el.noResults.hidden = state.products.length === 0 || list.length > 0;
        el.count.textContent = state.products.length ? `${number(list.length)} of ${number(state.products.length)} products` : '';
    }

    function tile(product) {
        const node = fromTemplate('pos-tile');
        const first = product.units[0];
        const out = product.stock <= 0;
        fill(node, {
            name: product.name,
            meta: product.units.length > 1 ? `${product.category.name} · ${product.units.length} units` : product.category.name,
            price: `${money(first.price)} / ${first.name}`,
        });
        const stock = node.querySelector('[data-slot="stock"]');
        if (out) stock.append(badge('danger', 'Out of stock'));
        else if (product.low_stock) stock.append(badge('warning', `${number(product.stock)} left`));
        else stock.textContent = `${number(product.stock)} ${product.base_unit}`;
        node.disabled = out;
        node.classList.toggle('ub-product-tile--out', out);
        node.dataset.product = String(product.id);
        return node;
    }

    function badge(variant, text) {
        const span = document.createElement('span');
        span.className = `ub-badge ub-badge--${variant}`;
        span.textContent = text;
        return span;
    }

    function choose(product) {
        if (product.units.length === 1) { add(product, product.units[0]); return; }
        el.unitsProduct.textContent = product.name;
        el.units.replaceChildren(...product.units.map((unit) => {
            const node = fromTemplate('pos-unit');
            const left = Math.floor(available(product) / unit.factor);
            fill(node, { name: unit.name, price: money(unit.price), meta: unit.factor > 1 ? `${unit.factor} ${product.base_unit} · ${number(Math.max(0, left))} available` : `${number(Math.max(0, left))} available` });
            node.disabled = left <= 0;
            node.addEventListener('click', () => { el.unitsDialog.close(); add(product, unit); });
            return node;
        }));
        el.unitsDialog.showModal();
    }

    // ------------------------------------------------------------ order
    function changed() {
        state.clientId = null; // a different order is a different checkout attempt
        hideAlert();
        renderOrder();
        renderTiles();
    }

    function add(product, unit) {
        const line = state.lines.find((l) => l.product.id === product.id && l.unit.id === unit.id);
        if (line) line.qty = Math.min(100000, line.qty + 1);
        else state.lines.push({ product, unit, qty: 1 });
        changed();
        toastLine(product, unit);
    }

    const live = q('[data-pos-live]');
    const announce = debounce((text) => { live.textContent = text; }, 50);
    function toastLine(product, unit) {
        announce(`${product.name} (${unit.name}) added. ${state.lines.reduce((n, l) => n + l.qty, 0)} items in the order.`);
    }

    function totals() {
        const subtotal = state.lines.reduce((sum, l) => sum + cents(l.unit.price) * l.qty, 0);
        const raw = canDiscount && el.discount ? el.discount.value.trim() : '';
        const discount = raw === '' ? 0 : cents(raw);
        const total = subtotal - (Number.isFinite(discount) ? discount : 0);
        const paid = paymentRows().reduce((sum, row) => {
            const value = row.querySelector('[data-pos-pay-amount]').value.trim();
            const c = value === '' ? 0 : cents(value);
            return sum + (Number.isFinite(c) ? c : 0);
        }, 0);
        return { subtotal, discount, total, paid };
    }

    function renderOrder() {
        el.lines.replaceChildren(...state.lines.map(lineNode));
        const count = state.lines.reduce((n, l) => n + l.qty, 0);
        el.empty.hidden = state.lines.length > 0;
        el.clear.disabled = state.lines.length === 0;
        el.countBadge.textContent = String(count);
        el.items.textContent = number(count);

        const t = totals();
        followTotal(t);
        const after = totals();
        el.subtotal.textContent = money(after.subtotal / 100);
        if (el.discountRow) {
            el.discountRow.hidden = !after.discount;
            el.discountTotal.textContent = Number.isFinite(after.discount) ? `− ${money(after.discount / 100)}` : 'Not a valid amount';
        }
        el.total.textContent = money(after.total / 100);
        renderBalance(after);
        renderCharge(after);
    }

    function lineNode(line, index) {
        const node = fromTemplate('pos-line');
        const label = `${line.product.name} (${line.unit.name})`;
        const short = line.product.stock < line.qty * line.unit.factor || available(line.product) < 0;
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
        hideAlert();
        el.search.focus();
    });

    // ------------------------------------------------------------ payments
    function paymentRows() {
        return [...el.payments.querySelectorAll('.ub-pay-row')];
    }

    function addPaymentRow(amountCents, auto) {
        const row = fromTemplate('pos-payment');
        const id = uid('pos-pay');
        [['method', '[data-pos-pay-method]'], ['amount', '[data-pos-pay-amount]'], ['reference', '[data-pos-pay-ref]']].forEach(([name, selector]) => {
            const input = row.querySelector(selector);
            input.id = `${id}-${name}`;
            row.querySelector(`[data-pos-label="${name}"]`).htmlFor = input.id;
        });
        row.dataset.auto = auto ? '1' : '0';
        row.querySelector('[data-pos-pay-amount]').value = amountCents > 0 ? String(amountCents / 100) : '';
        el.payments.append(row);
        return row;
    }

    // The first payment follows the total until the cashier types an amount.
    function followTotal(t) {
        const first = paymentRows()[0];
        if (!first || first.dataset.auto !== '1') return;
        const others = paymentRows().slice(1).reduce((sum, row) => sum + (cents(row.querySelector('[data-pos-pay-amount]').value) || 0), 0);
        const value = Math.max(0, t.total - others);
        first.querySelector('[data-pos-pay-amount]').value = value > 0 ? String(value / 100) : '';
    }

    el.addPayment.addEventListener('click', () => {
        const t = totals();
        paymentRows()[0].dataset.auto = '0';
        const row = addPaymentRow(Math.max(0, t.total - t.paid), false);
        row.querySelector('[data-pos-pay-method]').value = 'mobile_money';
        toggleReference(row);
        state.clientId = null;
        renderOrder();
        row.querySelector('[data-pos-pay-amount]').focus();
    });

    el.payments.addEventListener('input', (event) => {
        const row = event.target.closest('.ub-pay-row');
        if (event.target.matches('[data-pos-pay-amount]')) row.dataset.auto = '0';
        state.clientId = null;
        hideAlert();
        const t = totals();
        renderBalance(t);
        renderCharge(t);
    });
    el.payments.addEventListener('change', (event) => {
        if (event.target.matches('[data-pos-pay-method]')) toggleReference(event.target.closest('.ub-pay-row'));
        state.clientId = null;
    });
    el.payments.addEventListener('click', (event) => {
        if (!event.target.closest('[data-pos-pay-remove]')) return;
        event.target.closest('.ub-pay-row').remove();
        state.clientId = null;
        renderOrder();
        el.addPayment.focus();
    });

    function toggleReference(row) {
        row.querySelector('[data-pos-ref-field]').hidden = row.querySelector('[data-pos-pay-method]').value === 'cash';
    }

    function renderBalance(t) {
        const rest = t.total - t.paid;
        let text = '';
        let mode = '';
        if (!state.lines.length) text = '';
        else if (rest === 0) text = 'Paid in full.';
        else if (rest > 0) {
            mode = 'credit';
            text = state.customer
                ? `${money(rest / 100)} goes on ${state.customer.full_name}’s account (credit).`
                : `${money(rest / 100)} is not paid. Choose the customer who owes it, or add a payment.`;
        } else {
            mode = 'over';
            text = `Payments are ${money(-rest / 100)} more than the total. Correct the amounts.`;
        }
        el.balance.textContent = text;
        el.balance.dataset.state = mode;

        // The customer section exists only while part of the sale stays unpaid.
        const owing = mode === 'credit';
        if (el.customerBox.hidden === owing) {
            el.customerBox.hidden = !owing;
            if (owing && el.customerQ && !state.customer) searchCustomers(el.customerQ.value.trim());
        }

        if (el.overrideBox) {
            const c = state.customer;
            const over = c && rest > 0 && cents(c.current_debt) + rest > cents(c.credit_limit);
            el.overrideBox.hidden = !over;
            if (el.overrideBox.hidden) el.override.checked = false;
        }
    }

    function renderCharge(t) {
        const ready = state.lines.length > 0 && state.online && state.session && !state.saving;
        el.charge.disabled = !ready;
        el.charge.querySelector('span').textContent = state.saving ? 'Saving…' : (state.lines.length ? `Charge ${money(t.total / 100)}` : 'Charge');
    }

    // ------------------------------------------------------------ customer
    const searchCustomers = async (text) => {
        try {
            const response = await api('customers', { query: { q: text, status: 'active', per_page: 8 } });
            el.customerResults.replaceChildren(...response.data.map((c) => {
                const node = fromTemplate('pos-customer-option');
                fill(node, { name: c.full_name, meta: `${c.phone || c.customer_code || ''} · debt ${money(c.current_debt)}` });
                node.querySelector('button').addEventListener('click', () => pickCustomer(c));
                return node;
            }));
            if (!response.data.length) {
                const li = document.createElement('li');
                li.className = 'ub-muted';
                li.textContent = 'No active customer matches.';
                el.customerResults.replaceChildren(li);
            }
        } catch (error) {
            if (!error?.isSessionExpired) toast(error.message, { variant: 'danger' });
        }
    };
    const searchSoon = debounce(searchCustomers, 250);
    el.customerQ?.addEventListener('input', () => searchSoon(el.customerQ.value.trim()));

    function pickCustomer(customer) {
        state.customer = customer;
        state.clientId = null;
        fill(el.picked, { name: customer.full_name, credit: `Debt ${money(customer.current_debt)} · limit ${money(customer.credit_limit)}` });
        el.picked.hidden = false;
        el.customerQ.closest('.ub-field').hidden = true;
        el.customerResults.replaceChildren();
        renderOrder();
        el.picked.querySelector('[data-pos-customer-change]').focus();
    }
    q('[data-pos-customer-change]')?.addEventListener('click', () => {
        state.customer = null;
        el.picked.hidden = true;
        el.customerQ.closest('.ub-field').hidden = false;
        el.customerQ.value = '';
        searchCustomers('');
        renderOrder();
        el.customerQ.focus();
    });
    el.discount?.addEventListener('input', () => { state.clientId = null; hideAlert(); renderOrder(); });

    // ------------------------------------------------------------ cash session and connection
    async function loadSession() {
        try {
            const response = await api('cash/sessions/current');
            state.session = response.data;
            if (!state.session && el.opening && el.opening.value === '') el.opening.value = String(Number(response.suggested_opening || 0));
        } catch (error) {
            if (error?.isSessionExpired) return;
            state.session = undefined;
        }
        renderSession();
    }

    function renderSession() {
        const open = !!state.session;
        el.sessionBadge.className = `ub-badge ub-badge--${open ? 'success' : (state.session === null ? 'warning' : 'neutral')}`;
        el.sessionText.textContent = open ? `Cash session open since ${String(state.session.opened_at || '').slice(11, 16)}`
            : (state.session === null ? 'No cash session' : 'Cash session unknown');
        el.noSession.hidden = state.session !== null;
        renderCharge(totals());
    }

    el.openForm?.addEventListener('ub:api-success', (event) => {
        el.openDialog.close();
        state.session = event.detail?.data || null;
        toast('Cash session opened.', { variant: 'success' });
        loadSession();
    });

    function renderConnection() {
        el.offline.hidden = state.online;
        el.offlineBadge.hidden = state.online;
        renderCharge(totals());
    }
    window.addEventListener('online', () => { state.online = true; renderConnection(); loadSession(); });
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
        const t = totals();
        const owing = t.total > t.paid;
        return {
            client_id: state.clientId,
            items: state.lines.map((l) => ({ product_id: l.product.id, unit_id: l.unit.id, quantity: l.qty })),
            payments: paymentRows().map((row) => ({
                method: row.querySelector('[data-pos-pay-method]').value,
                amount: row.querySelector('[data-pos-pay-amount]').value.trim().replace(/,/g, ''),
                reference: row.querySelector('[data-pos-ref-field]').hidden ? '' : row.querySelector('[data-pos-pay-ref]').value.trim(),
            })).filter((p) => p.amount !== ''),
            discount: canDiscount && el.discount ? el.discount.value.trim().replace(/,/g, '') : '',
            customer_id: owing ? (state.customer?.id ?? '') : '', // fully paid sales are walk-in
            customer_other: '',
            override_limit: !!el.override?.checked,
        };
    }

    el.charge.addEventListener('click', async () => {
        if (state.saving || el.charge.disabled) return;
        state.clientId ??= clientKey(); // kept for retries of this exact order
        state.saving = true;
        el.charge.setAttribute('aria-busy', 'true');
        hideAlert();
        renderCharge(totals());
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
            if (error.errors?.cash_session) loadSession();
        } finally {
            state.saving = false;
            el.charge.removeAttribute('aria-busy');
            renderCharge(totals());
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
            const target = { discount: el.discount, customer_id: el.customerQ }[key];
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
        loadCatalogue(); // fresh stock figures for the next sale
    }

    function resetOrder() {
        state.lines = [];
        state.clientId = null;
        state.customer = null;
        el.payments.replaceChildren();
        addPaymentRow(0, true);
        if (el.discount) el.discount.value = '';
        if (el.override) el.override.checked = false;
        if (el.picked) { el.picked.hidden = true; el.customerQ.closest('.ub-field').hidden = false; el.customerQ.value = ''; }
        changed();
    }
    el.done.addEventListener('close', () => el.search.focus());

    // ------------------------------------------------------------ search and filters
    el.search.addEventListener('input', () => { state.query = el.search.value; renderTiles(); });
    el.searchForm.addEventListener('submit', (event) => {
        event.preventDefault();
        // A scanner types the barcode and Enter: add the single exact match.
        const text = el.search.value.trim();
        const exact = state.products.filter((p) => (p.barcode && p.barcode === text) || (p.code && p.code.toLowerCase() === text.toLowerCase()));
        const list = exact.length ? exact : state.products.filter(matches);
        if (list.length === 1 && list[0].stock > 0) {
            choose(list[0]);
            el.search.value = '';
            state.query = '';
            renderTiles();
        }
    });
    el.chips.addEventListener('click', (event) => {
        const chip = event.target.closest('[data-category]');
        if (!chip) return;
        state.category = Number(chip.dataset.category);
        el.chips.querySelectorAll('[data-category]').forEach((c) => c.setAttribute('aria-pressed', String(c === chip)));
        renderTiles();
    });
    el.tiles.addEventListener('click', (event) => {
        const button = event.target.closest('[data-product]');
        if (!button || button.disabled) return;
        choose(state.products.find((p) => p.id === Number(button.dataset.product)));
    });
    document.querySelectorAll('[data-pos-refresh]').forEach((button) => button.addEventListener('click', () => { loadCatalogue(); loadSession(); }));

    // ------------------------------------------------------------ start
    addPaymentRow(0, true);
    renderConnection();
    renderOrder();
    loadSession();
    loadCatalogue();
}
