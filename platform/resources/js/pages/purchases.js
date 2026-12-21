// F4b purchases (D-078/D-079) over the accepted B5/B6 API: list, new purchase and the purchase page with
// confirm, payment and cancel. The server computes every total, stock change and cost; the line totals of
// the form are previews. Payments, confirm and cancel take no client_id (F4-1): buttons lock while
// saving and a lost answer reloads the purchase instead of retrying.
import { api } from '../api';
import { toast } from '../ui/toast';
import { money, number, dateText, dateTimeText, todayKigali, cents, fromCents } from '../lib/format';
import { setPageTitle } from '../lib/page-title';
import { fromTemplate, fill, fieldError, clearFieldErrors } from '../lib/dom';
import { createListPage, rowActions } from '../lib/list-page';
import { fetchAll } from '../lib/fetch-all';
import { initTableSearch } from '../lib/table-search';
import { hold, leave, release } from '../lib/leave';

// Search inside the detail tables (items, payments): filtered in the page as the rows load.
document.querySelectorAll('[data-table-filter]').forEach(initTableSearch);

const STATUS = { pending: ['warning', 'Draft'], confirmed: ['success', 'Confirmed'], cancelled: ['danger', 'Cancelled'] };

function badge(status) {
    const [variant, label] = STATUS[status] || ['neutral', status];
    const span = document.createElement('span');
    span.className = `ub-badge ub-badge--${variant}`;
    span.textContent = label;
    return span;
}

const byName = (a, b) => a.name.localeCompare(b.name);
const lost = (error) => error?.isNetwork || (error?.status ?? 0) >= 500;

/**
 * Payment state of a purchase from its totals (the status itself stays the lifecycle: draft, confirmed,
 * cancelled; the server keeps it so). Shown beside the status, never stored.
 */
function paymentState(p) {
    const total = cents(p.total_cost);
    const paid = cents(p.amount_paid);
    if (total > 0 && paid >= total) return ['success', 'Paid'];
    if (paid > 0) return ['info', 'Partly paid'];
    return ['neutral', 'Unpaid'];
}

function paymentBadge(p) {
    const [variant, label] = paymentState(p);
    const span = document.createElement('span');
    span.className = `ub-badge ub-badge--${variant}`;
    span.textContent = label;
    return span;
}

function formAlert(form, message) {
    const alert = form.querySelector('[data-ub-form-error]');
    alert.querySelector('[data-ub-form-error-text]').textContent = message;
    alert.hidden = false;
    alert.focus?.();
}

// ------------------------------------------------------------------ cash payments
// Cash paid to a supplier comes out of the open cash session (B6 CashLedger): refused without an open
// session or beyond the cash expected in the drawer. The page shows the drawer before saving and turns a
// refusal into a clear explanation; the server still decides (no rule here).
const OTHER_METHODS = 'Mobile Money, Bank or Card';

/** @returns {Promise<{open: boolean, expected: number}|undefined>} undefined when this role cannot see the session */
async function cashDrawer(root) {
    if (root.dataset.canCash !== '1') return undefined;
    try {
        const response = await api('cash/sessions/current');
        return response.data ? { open: true, expected: Number(response.summary?.expected ?? 0) } : { open: false, expected: 0 };
    } catch {
        return undefined;
    }
}

function amountOf(input) {
    const value = Number(String(input?.value || '').replace(/,/g, '').trim());
    return Number.isFinite(value) ? value : 0;
}

/** Fills the note under the payment method. */
function renderCashNote(note, drawer, method, amount) {
    let text;
    let tone = '';
    if (method !== 'cash') {
        text = 'Paid outside the cash drawer; the cash session is not touched.';
    } else if (drawer === undefined) {
        text = 'Cash comes out of the open cash session and is refused if no session is open or the drawer holds less than the amount.';
    } else if (!drawer.open) {
        text = `No cash session is open, so cash cannot be paid. Choose ${OTHER_METHODS}, or open a cash session on the point of sale first.`;
        tone = 'danger';
    } else if (amount > drawer.expected) {
        text = `The cash session holds ${money(drawer.expected)} in the drawer, less than ${money(amount)}. Pay with ${OTHER_METHODS}, or pay at most ${money(drawer.expected)} in cash.`;
        tone = 'danger';
    } else {
        text = `Taken from the open cash session, which holds ${money(drawer.expected)} in the drawer.`;
    }
    note.textContent = text;
    note.className = `ub-cash-note${tone ? ` ub-cash-note--${tone}` : ''}`;
}

/** A clear message for a cash refusal from the server, or null for any other error. */
function cashRefusal(errors, amount) {
    const messages = Object.values(errors || {}).flat().map(String);
    const short = messages.find((m) => /^Not enough cash in the drawer/i.test(m));
    if (short) {
        const expected = short.match(/Expected cash is ([\d,.]+) RWF/i)?.[1];
        return `Cash payment refused by the cash session: the drawer holds ${expected ? `${expected} RWF` : 'less'}${amount ? `, less than ${money(amount)}` : ''}. Pay with ${OTHER_METHODS}, pay a smaller part in cash, or add cash to the session (deposit) first.`;
    }
    if (messages.some((m) => /cash session/i.test(m))) {
        return `Cash payment refused: no cash session is open. Cash paid to a supplier must come out of the till. Choose ${OTHER_METHODS}, or open a cash session on the point of sale first.`;
    }
    return null;
}

// ================================================================== list
const LINES_SHOWN = 3;

/** Products, quantity and buying price (unit cost per purchased unit) of a purchase, one line per item (D-084). */
function fillLines(row, items) {
    const lists = { product: [], quantity: [], cost: [] };
    items.slice(0, LINES_SHOWN).forEach((item) => {
        lists.product.push(item.product_name);
        lists.quantity.push(`${number(item.quantity)} ${item.unit_name}`);
        lists.cost.push(money(item.unit_cost));
    });
    if (items.length > LINES_SHOWN) {
        const more = `+${number(items.length - LINES_SHOWN)} more`;
        lists.product.push(more);
        lists.quantity.push('');
        lists.cost.push('');
    }
    Object.entries(lists).forEach(([name, values]) => {
        row.querySelector(`[data-lines="${name}"]`).replaceChildren(...values.map((text, index) => {
            const li = document.createElement('li');
            li.textContent = text || ' ';
            if (index >= LINES_SHOWN) li.className = 'ub-muted';
            if (name === 'product') li.title = text;
            if (name === 'cost' && items[index]) li.title = `${text} per ${items[index].unit_name}`;
            return li;
        }));
    });
}

const listRoot = document.querySelector('[data-ub-purchases]');
if (listRoot) {
    const select = listRoot.querySelector('[data-purchases-suppliers]');
    const wanted = new URLSearchParams(window.location.search).get('supplier') || '';
    const page = createListPage({
        root: listRoot, endpoint: 'purchases', noun: ['purchase', 'purchases'],
        render: (p) => {
            const node = fromTemplate('purchase-row');
            fill(node, {
                reference: p.reference_no, date: dateText(p.purchase_date), supplier: p.supplier_name || '',
                when: [dateText(p.purchase_date), p.supplier_name].filter(Boolean).join(' · '),
                total: money(p.total_cost), paid: money(p.amount_paid), balance: money(p.balance),
            });
            node.querySelector('a').href = `/purchases/${p.id}`;
            const statusCell = node.querySelector('[data-slot="status"]');
            statusCell.append(badge(p.status));
            if (p.status !== 'cancelled') statusCell.append(paymentBadge(p));
            rowActions(node, { name: `purchase ${p.reference_no}`, view: `/purchases/${p.id}` });
            fillLines(node, p.items || []);
            const invoice = node.querySelector('[data-row-receipt]');
            invoice.href = `/purchases/${p.id}/invoice?print=1`;
            invoice.setAttribute('aria-label', `Print the invoice of purchase ${p.reference_no}`);
            return node;
        },
    });
    fetchAll('suppliers').then((rows) => {
        rows.sort(byName).forEach((s) => select.add(new Option(s.name, String(s.id))));
        select.value = wanted;
    }).catch(() => {}).finally(() => page.load()); // keeps a supplier filter from the URL
}

// ================================================================== new purchase
const formRoot = document.querySelector('[data-ub-purchase-form]');
if (formRoot) initForm(formRoot);

function initForm(root) {
    const form = root.querySelector('[data-purchase-form]');
    const f = form.elements;
    const lines = root.querySelector('[data-purchase-lines]');
    const itemsError = root.querySelector('[data-purchase-items-error]');
    const totalText = root.querySelector('[data-purchase-total]');
    const supplierSelect = root.querySelector('[data-purchase-suppliers]');
    const other = root.querySelector('[data-purchase-other]');
    const save = root.querySelector('[data-purchase-save]');
    let products = [];
    let saving = false;
    let dirty = false;

    f.purchase_date.value = todayKigali();
    f.purchase_date.max = todayKigali();

    const product = (id) => products.find((p) => String(p.id) === String(id));

    function addLine(focus = true) {
        const node = fromTemplate('purchase-line');
        const key = `line-${lines.children.length + 1}-${Date.now().toString(36)}`;
        node.querySelectorAll('[data-line]').forEach((el) => {
            const name = el.dataset.line;
            if (!['product', 'unit', 'quantity', 'cost'].includes(name)) return;
            el.id = `${key}-${name}`;
            node.querySelector(`[data-label="${name}"]`).htmlFor = el.id;
        });
        const productSelect = node.querySelector('[data-line="product"]');
        products.forEach((p) => productSelect.add(new Option(p.name, String(p.id))));
        productSelect.addEventListener('change', () => { fillUnits(node); recalc(); });
        node.querySelector('[data-line="unit"]').addEventListener('change', () => { suggestCost(node); recalc(); });
        node.querySelectorAll('[data-line="quantity"], [data-line="cost"]').forEach((el) => el.addEventListener('input', recalc));
        node.querySelector('[data-line-remove]').addEventListener('click', () => {
            node.remove();
            if (!lines.children.length) addLine(false);
            renumber();
            recalc();
            root.querySelector('[data-purchase-line-add]').focus();
        });
        lines.append(node);
        renumber();
        if (focus) productSelect.focus();
    }

    function renumber() {
        [...lines.children].forEach((line, i) => {
            line.setAttribute('aria-label', `Item ${i + 1}`);
            line.querySelector('[data-line-remove]').setAttribute('aria-label', `Remove item ${i + 1}`);
        });
    }

    function fillUnits(line) {
        const p = product(line.querySelector('[data-line="product"]').value);
        const unit = line.querySelector('[data-line="unit"]');
        unit.replaceChildren(...(p?.units || []).map((u) => new Option(u.is_base ? u.unit_name : `${u.unit_name} of ${number(u.conversion_factor)} ${p.base_unit}`, String(u.id))));
        suggestCost(line);
    }

    // The cost field starts from the product's purchase price per base unit × the unit's size; it can be changed.
    function suggestCost(line) {
        const p = product(line.querySelector('[data-line="product"]').value);
        const u = (p?.units || []).find((x) => String(x.id) === line.querySelector('[data-line="unit"]').value);
        const cost = line.querySelector('[data-line="cost"]');
        if (!p || !u || cost.dataset.touched === '1') return;
        cost.value = String(fromCents(cents(p.purchase_price) * Number(u.conversion_factor)));
    }

    function recalc() {
        dirty = true;
        let total = 0;
        [...lines.children].forEach((line) => {
            const p = product(line.querySelector('[data-line="product"]').value);
            const u = (p?.units || []).find((x) => String(x.id) === line.querySelector('[data-line="unit"]').value);
            const qty = Number(line.querySelector('[data-line="quantity"]').value);
            const costText = line.querySelector('[data-line="cost"]').value.replace(/,/g, '').trim();
            const ok = p && u && Number.isInteger(qty) && qty > 0 && costText !== '' && Number.isFinite(Number(costText));
            const lineCents = ok ? qty * cents(costText) : 0;
            total += lineCents;
            line.querySelector('[data-line="total"]').textContent = ok ? money(fromCents(lineCents)) : '–';
            line.querySelector('[data-line="base"]').textContent = ok ? `${number(qty * Number(u.conversion_factor))} ${p.base_unit} into stock` : '';
        });
        totalText.textContent = money(fromCents(total));
    }

    lines.addEventListener('input', (event) => { if (event.target.matches('[data-line="cost"]')) event.target.dataset.touched = '1'; });
    supplierSelect.addEventListener('change', () => {
        other.hidden = supplierSelect.value !== '__other__';
        if (!other.hidden) f.supplier_other.focus();
    });
    root.querySelector('[data-purchase-line-add]').addEventListener('click', () => addLine());
    form.addEventListener('input', () => { dirty = true; });
    const cashNote = root.querySelector('[data-cash-note]');
    let drawer;
    const updateCash = () => renderCashNote(cashNote, drawer, f.payment_method.value, amountOf(f.amount_paid));
    f.payment_method.addEventListener('change', updateCash);
    f.amount_paid.addEventListener('input', updateCash);
    cashDrawer(root).then((d) => { drawer = d; updateCash(); });
    window.addEventListener('beforeunload', (event) => { if (dirty && !saving) { event.preventDefault(); event.returnValue = ''; } });

    Promise.all([fetchAll('suppliers', { status: 'active' }), fetchAll('products', { status: 'active' })]).then(([suppliers, rows]) => {
        suppliers.sort(byName).forEach((s) => supplierSelect.add(new Option(s.business_name ? `${s.name} (${s.business_name})` : s.name, String(s.id))));
        supplierSelect.add(new Option('Other / new supplier…', '__other__'));
        products = rows.sort(byName);
        addLine(false);
        const wanted = new URLSearchParams(window.location.search).get('supplier');
        if (wanted) supplierSelect.value = wanted;
        form.removeAttribute('aria-busy');
        dirty = false;
    }).catch(() => formAlert(form, 'Suppliers and products could not be loaded. Reload the page to try again.'));

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (saving) return;
        clearFieldErrors(form);
        form.querySelector('[data-ub-form-error]').hidden = true;
        const items = [...lines.children].map((line) => ({
            product_id: line.querySelector('[data-line="product"]').value,
            unit_id: line.querySelector('[data-line="unit"]').value,
            quantity: line.querySelector('[data-line="quantity"]').value.trim(),
            unit_cost: line.querySelector('[data-line="cost"]').value.replace(/,/g, '').trim(),
        }));
        const body = {
            supplier_id: f.supplier_id.value, supplier_other: f.supplier_other.value.trim(), purchase_date: f.purchase_date.value,
            notes: f.notes.value.trim(), amount_paid: f.amount_paid.value.replace(/,/g, '').trim() || '0', payment_method: f.payment_method.value, items,
        };
        saving = true;
        save.disabled = true;
        save.setAttribute('aria-busy', 'true');
        try {
            const { data } = await api('purchases', { method: 'POST', body });
            dirty = false;
            leave(`/purchases/${data.id}?created=1`, save);
        } catch (error) {
            saving = false;
            release(save);
            if (error?.isSessionExpired) return;
            if (error?.isValidation) {
                let first = null;
                Object.entries(error.errors || {}).forEach(([name, messages]) => {
                    const list = [].concat(messages);
                    if (name === 'items' || name.startsWith('items.')) {
                        itemsError.textContent = list.join(' ');
                        itemsError.hidden = false;
                        first ||= root.querySelector('[data-purchase-line-add]');
                        return;
                    }
                    const input = name === 'supplier_id' && !other.hidden ? f.supplier_other : f[name];
                    if (input) { fieldError(input, list[0]); first ||= input; }
                });
                const refusal = cashRefusal(error.errors, amountOf(f.amount_paid));
                if (refusal) { formAlert(form, refusal); cashDrawer(root).then((d) => { drawer = d; updateCash(); }); }
                if (first) first.focus(); else if (!refusal) formAlert(form, error.message);
            } else if (lost(error)) {
                formAlert(form, 'The answer was lost. Check the purchases list before saving again, so the purchase is not recorded twice.');
            } else {
                formAlert(form, error?.message || 'The purchase could not be saved. Try again.');
            }
        }
    });
}

// ================================================================== purchase page
const pageRoot = document.querySelector('[data-ub-purchase]');
if (pageRoot) initPurchase(pageRoot);

function initPurchase(root) {
    const id = Number(root.dataset.ubPurchase);
    const q = (selector) => document.querySelector(selector);
    const body = q('[data-purchase-body]');
    const error = q('[data-purchase-error]');
    const open = { confirm: q('[data-purchase-confirm-open]'), pay: q('[data-purchase-pay-open]'), cancel: q('[data-purchase-cancel-open]') };
    let purchase = null;
    const busy = new Set();

    function render(p) {
        purchase = p;
        const status = q('[data-purchase-status]');
        const [variant, label] = STATUS[p.status] || ['neutral', p.status];
        status.className = `ub-badge ub-badge--${variant}`;
        status.textContent = label;
        const pay = q('[data-purchase-payment]');
        const [payVariant, payLabel] = paymentState(p);
        pay.className = `ub-badge ub-badge--${payVariant}`;
        pay.textContent = payLabel;
        pay.hidden = p.status === 'cancelled';
        Object.entries({ total_cost: p.total_cost, amount_paid: p.amount_paid, balance: p.balance })
            .forEach(([key, value]) => { q(`[data-purchase-sum="${key}"]`).textContent = money(value); });
        const details = q('[data-purchase-details]');
        fill(details, {
            supplier: p.supplier_name,
            supplier_sub: [p.business_name, p.supplier_phone].filter(Boolean).join(' · '),
            date: dateText(p.purchase_date),
            created: [p.created_name, dateTimeText(p.created_at)].filter(Boolean).join(', '),
            confirmed: [p.confirmed_name, dateTimeText(p.confirmed_at)].filter(Boolean).join(', '),
            cancelled: [p.cancelled_name, dateTimeText(p.cancelled_at)].filter(Boolean).join(', '),
            notes: p.notes || '',
        });
        details.querySelector('a').href = `/suppliers/${p.supplier_id}`;
        details.querySelectorAll('[data-when="confirmed"]').forEach((el) => { el.hidden = !p.confirmed_at; });
        details.querySelectorAll('[data-when="cancelled"]').forEach((el) => { el.hidden = !p.cancelled_at; });
        details.querySelectorAll('[data-when="notes"]').forEach((el) => { el.hidden = !p.notes; });
        q('[data-purchase-items]').replaceChildren(...(p.items || []).map((item) => fill(fromTemplate('purchase-item-row'), {
            product: item.product_name,
            code: item.product_code || '',
            quantity: `${number(item.quantity)} ${item.unit_name}`,
            base: `${number(item.base_quantity)} ${item.base_unit}`,
            cost: money(item.unit_cost),
            total: money(item.total_cost),
        })));
        q('[data-purchase-draft-note]').hidden = p.status !== 'pending';
        q('[data-purchase-cancelled-note]').hidden = p.status !== 'cancelled';
        q('[data-purchase-cancelled-text]').textContent = p.status === 'cancelled' ? `Cancelled: ${p.cancel_reason || 'no reason given'}. The purchase is kept for the history.` : '';
        open.confirm.hidden = p.status !== 'pending';
        open.cancel.hidden = p.status === 'cancelled';
        open.pay.hidden = p.status === 'cancelled' || cents(p.balance) <= 0;
        q('[data-purchase-confirm-list]').replaceChildren(...(p.items || []).map((item) => {
            const li = document.createElement('li');
            li.textContent = `+${number(item.base_quantity)} ${item.base_unit} of ${item.product_name}`;
            return li;
        }));
        q('[data-purchase-pay-owed]').textContent = `Still owed: ${money(p.balance)} of ${money(p.total_cost)}.`;
        q('[data-purchase-cancel-text]').textContent = p.status === 'confirmed'
            ? 'The goods of this purchase go back out of stock (refused if some were already sold). Payments already made stay recorded. The purchase is kept, not deleted.'
            : 'This draft will be kept as cancelled; it never added stock. Payments already made stay recorded.';
        body.removeAttribute('aria-busy');
    }

    async function load() {
        error.hidden = true;
        try {
            render((await api(`purchases/${id}`)).data);
            body.hidden = false;
        } catch (e) {
            if (e?.isSessionExpired) return;
            body.hidden = true;
            error.hidden = false;
        }
    }

    const messages = { confirm: 'Purchase confirmed. The goods are in stock.', pay: 'Payment recorded.', cancel: 'Purchase cancelled.' };
    document.querySelectorAll('[data-purchase-action]').forEach((form) => {
        const action = form.dataset.purchaseAction;
        const dialog = form.closest('dialog');
        const submit = form.querySelector('[type="submit"]');
        dialog.addEventListener('cancel', (event) => { if (busy.has(action)) event.preventDefault(); });
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (busy.has(action)) return;
            clearFieldErrors(form);
            form.querySelector('[data-ub-form-error]').hidden = true;
            const payload = action === 'pay'
                ? { amount: form.elements.amount.value.replace(/,/g, '').trim(), payment_method: form.elements.payment_method.value }
                : action === 'cancel' ? { reason: form.elements.reason.value.trim() } : {};
            busy.add(action);
            hold(submit);
            try {
                render((await api(`purchases/${id}/${action}`, { method: 'POST', body: payload })).data);
                dialog.close();
                toast(messages[action], { variant: 'success' });
            } catch (e) {
                if (e?.isSessionExpired) return;
                if (e?.isValidation) {
                    let first = null;
                    Object.entries(e.errors || {}).forEach(([name, list]) => {
                        const input = form.elements[name];
                        if (input) { fieldError(input, [].concat(list)[0]); first ||= input; }
                    });
                    const refusal = action === 'pay' ? cashRefusal(e.errors, amountOf(form.elements.amount)) : null;
                    if (refusal) { formAlert(form, refusal); refreshDrawer(); }
                    if (first) first.focus(); else if (!refusal) formAlert(form, e.message);
                } else if (lost(e)) {
                    // F4-1: no client_id. Never retry by itself; reload what the server holds now.
                    formAlert(form, 'The answer was lost. The purchase has been reloaded: check it before trying again.');
                    load();
                } else {
                    formAlert(form, e?.message || 'That did not work. Try again.');
                }
            } finally {
                busy.delete(action);
                release(submit);
            }
        });
    });

    // Opening a dialog starts it clean; the payment proposes the amount still owed.
    document.addEventListener('click', (event) => {
        const opener = event.target.closest('[data-purchase-pay-open], [data-purchase-cancel-open], [data-purchase-confirm-open]');
        if (!opener || !purchase) return;
        const dialog = document.getElementById(opener.dataset.ubOpen);
        const form = dialog.querySelector('form');
        form.reset();
        clearFieldErrors(form);
        form.querySelector('[data-ub-form-error]').hidden = true;
        if (form.elements.amount) {
            form.elements.amount.value = String(Number(purchase.balance));
            refreshDrawer(true);
        }
    });

    // Payment dialog: the cash drawer is shown before saving; when it cannot cover the balance the
    // method starts on Mobile Money (a default the user can change, never a rule).
    const payForm = document.querySelector('[data-purchase-action="pay"]');
    const payNote = payForm.querySelector('[data-cash-note]');
    let drawer;
    const updatePayNote = () => renderCashNote(payNote, drawer, payForm.elements.payment_method.value, amountOf(payForm.elements.amount));
    async function refreshDrawer(pickMethod = false) {
        updatePayNote();
        drawer = await cashDrawer(root);
        if (pickMethod && drawer && (!drawer.open || drawer.expected < amountOf(payForm.elements.amount))) {
            payForm.elements.payment_method.value = 'mobile_money';
        }
        updatePayNote();
    }
    payForm.elements.payment_method.addEventListener('change', updatePayNote);
    payForm.elements.amount.addEventListener('input', updatePayNote);
    q('[data-purchase-retry]').addEventListener('click', load);
    if (new URLSearchParams(window.location.search).get('created') === '1') {
        toast('Purchase saved as a draft. Confirm it when the goods arrive.', { variant: 'success' });
        window.history.replaceState(null, '', window.location.pathname);
    }
    load();
}

// ================================================================== printable invoice
const invoiceRoot = document.querySelector('[data-ub-purchase-invoice]');
if (invoiceRoot) initInvoice(invoiceRoot);

async function initInvoice(root) {
    const show = (selector, visible) => root.querySelectorAll(selector).forEach((el) => { el.hidden = !visible; });
    root.querySelector('[data-invoice-print]').addEventListener('click', () => window.print());
    try {
        const { data: p } = await api(`purchases/${root.dataset.ubPurchaseInvoice}`);
        const body = root.querySelector('[data-invoice-body]');
        fill(body, {
            supplier: p.supplier_name || '',
            business: p.business_name || '',
            phone: p.supplier_phone || '',
            recorded: p.created_name ? `Recorded by ${p.created_name}` : '',
            reference: p.reference_no,
            date: dateText(p.purchase_date),
            status: (STATUS[p.status] || [null, p.status])[1],
            payment: paymentState(p)[1],
            confirmed: dateTimeText(p.confirmed_at),
            notes: p.notes || '',
            cancelled: p.status === 'cancelled' ? `${dateTimeText(p.cancelled_at)}${p.cancelled_name ? ` by ${p.cancelled_name}` : ''}: ${p.cancel_reason || 'no reason given'}` : '',
            subtotal: money(p.total_cost),
            total: money(p.total_cost),
            paid: money(p.amount_paid),
            balance: money(p.balance),
        });
        body.querySelector('[data-invoice-lines]').replaceChildren(...(p.items || []).map((item, index) => fill(fromTemplate('invoice-line'), {
            no: String(index + 1),
            product: item.product_name,
            detail: [item.product_code, `${number(item.base_quantity)} ${item.base_unit} into stock`].filter(Boolean).join(' · '),
            quantity: `${number(item.quantity)} ${item.unit_name}`,
            cost: money(item.unit_cost),
            amount: money(item.total_cost),
        })));
        show('[data-invoice-when="confirmed"]', !!p.confirmed_at);
        show('[data-invoice-when="notes"]', !!p.notes);
        show('[data-invoice-when="cancelled"]', p.status === 'cancelled');
        show('[data-invoice-cancelled]', p.status === 'cancelled');
        setPageTitle(`Purchase invoice ${p.reference_no}`);
        body.hidden = false;
        show('[data-invoice-loading]', false);
        if (new URLSearchParams(window.location.search).get('print') === '1') window.print();
    } catch (e) {
        show('[data-invoice-loading]', false);
        if (!e?.isSessionExpired) show('[data-invoice-error]', true);
    }
}
