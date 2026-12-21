// F4c customers and debts (D-078/D-079) over the accepted B4/B6 API: the customers list, the customer
// page (details, debts, payments, record a payment) and the printable statement. Balances are the
// server's: a payment is spread over the oldest debts by the server, and the page reloads what it saved.
import { api } from '../api';
import { toast } from '../ui/toast';
import { money, cents, dateText, dateTimeText, METHOD_LABELS } from '../lib/format';
import { setPageTitle } from '../lib/page-title';
import { fromTemplate, fill } from '../lib/dom';
import { createListPage, rowActions } from '../lib/list-page';
import { bindActionForm, resetActionForm, amountValue } from '../lib/action-form';
import { cashDrawer, amountNumber, renderCashNote, cashRefusal } from '../lib/cash-drawer';
import { leave } from '../lib/leave';

const STATUS = { active: ['success', 'Active'], inactive: ['neutral', 'Inactive'], blocked: ['danger', 'Blocked'] };
const DEBT_STATUS = { open: ['warning', 'Unpaid'], partial: ['info', 'Partly paid'], paid: ['success', 'Paid'], cancelled: ['neutral', 'Cancelled'] };

function badge([variant, label]) {
    const span = document.createElement('span');
    span.className = `ub-badge ub-badge--${variant}`;
    span.textContent = label;
    return span;
}

/** "Payment (mobile_money)" (statement) → "Payment (Mobile Money)". */
const methodWords = (text) => String(text || '').replace(/\((\w+)\)/, (all, method) => `(${METHOD_LABELS[method] || method})`);

// ================================================================== list
const listRoot = document.querySelector('[data-ub-customers]');
if (listRoot) {
    const canToggle = listRoot.dataset.canToggle === '1';
    const page = createListPage({
        root: listRoot, endpoint: 'customers', noun: ['customer', 'customers'],
        ...(canToggle ? { bulk: { label: (c) => c.full_name, toggle: (c) => `customers/${c.id}/toggle` } } : {}),
        render: (c) => {
            const node = fromTemplate('customers-row');
            fill(node, {
                name: c.full_name, code: c.customer_code || '', phone: c.phone || '–',
                limit: cents(c.credit_limit) > 0 ? money(c.credit_limit) : 'No credit',
            });
            node.querySelector('a').href = `/customers/${c.id}`;
            const owes = node.querySelector('[data-slot="owes"]');
            owes.textContent = cents(c.current_debt) > 0 ? money(c.current_debt) : '–';
            if (cents(c.current_debt) > 0) owes.classList.add('ub-amount--owed');
            node.querySelector('[data-slot="status"]').append(badge(STATUS[c.status] || ['neutral', c.status]));
            rowActions(node, { name: c.full_name, view: `/customers/${c.id}`, edit: `/customers/${c.id}?edit=1` });
            return node;
        },
    });
    document.querySelector('[data-customer-new-form]')?.addEventListener('ub:api-success', (event) => {
        leave(`/customers/${event.detail.data.id}?created=1`, event.target.querySelector('button[type="submit"]'));
    });
    page.load();
}

// ================================================================== customer page
const customerRoot = document.querySelector('[data-ub-customer]');
if (customerRoot) initCustomer(customerRoot);

function initCustomer(root) {
    const id = Number(root.dataset.ubCustomer);
    const q = (selector) => document.querySelector(selector);
    const el = {
        body: q('[data-customer-body]'), error: q('[data-customer-error]'), status: q('[data-customer-status]'),
        form: q('[data-customer-form]'), code: q('[data-customer-code]'), payOpen: q('[data-customer-pay-open]'),
        payForm: q('[data-customer-pay-form]'), payOwed: q('[data-customer-pay-owed]'),
        toggleOpen: q('[data-customer-toggle-open]'), toggleDialog: q('#customer-toggle'), toggleForm: q('[data-customer-toggle-form]'),
        toggleText: q('[data-customer-toggle-text]'), toggleSubmit: q('[data-customer-toggle-submit]'),
    };
    let customer = null;
    let drawer;
    let editFocus = new URLSearchParams(window.location.search).get('edit') === '1';

    function render(c) {
        customer = c;
        const f = el.form.elements;
        f.full_name.value = c.full_name || '';
        f.phone.value = c.phone || '';
        f.address.value = c.address || '';
        if (f.credit_limit) f.credit_limit.value = String(Number(c.credit_limit || 0));
        if (f.status) f.status.value = c.status;
        el.code.textContent = c.customer_code ? `Customer code ${c.customer_code}` : '';
        el.form.removeAttribute('aria-busy');
        el.status.className = `ub-badge ub-badge--${(STATUS[c.status] || ['neutral'])[0]}`;
        el.status.textContent = (STATUS[c.status] || [null, c.status])[1];

        const owed = cents(c.current_debt);
        const limit = cents(c.credit_limit);
        const sum = (key, text) => { root.querySelector(`[data-customer-sum="${key}"]`).textContent = text; };
        sum('owed', money(c.current_debt));
        sum('limit', limit > 0 ? money(c.credit_limit) : 'No credit');
        sum('available', limit > 0 ? money(Math.max(0, limit - owed) / 100) : '–');
        sum('available_note', limit <= 0 ? 'A credit limit of 0 allows no credit sales.'
            : (owed > limit ? `Over the limit by ${money((owed - limit) / 100)}.` : (c.status !== 'active' ? 'Not active: no new credit.' : '')));
        if (el.payOpen) el.payOpen.hidden = owed <= 0;

        if (el.toggleOpen) {
            const active = c.status === 'active';
            el.toggleOpen.querySelector('span').textContent = active ? 'Deactivate' : 'Activate';
            el.toggleDialog.querySelector('h2').textContent = active ? 'Deactivate customer' : 'Activate customer';
            el.toggleText.textContent = active
                ? `${c.full_name} will no longer be offered for credit sales. Debts and payments stay unchanged and can still be paid.`
                : `${c.full_name} can buy on credit again, within the credit limit.`;
            el.toggleSubmit.querySelector('span').textContent = active ? 'Deactivate' : 'Activate';
        }
        el.error.hidden = true;
        el.body.hidden = false;
        if (editFocus) {
            editFocus = false;
            el.form.scrollIntoView({ block: 'start' });
            f.full_name.focus({ preventScroll: true });
        }
    }

    async function loadCustomer() {
        try {
            render((await api(`customers/${id}`)).data);
        } catch (error) {
            if (error?.isSessionExpired) return;
            el.body.hidden = true;
            el.error.hidden = false;
        }
    }

    const debts = createListPage({
        root: q('[data-customer-debts]'), endpoint: `customers/${id}/debts`, noun: ['debt', 'debts'], perPage: 10, urlState: false,
        render: (d) => {
            const node = fromTemplate('customer-debt-row');
            fill(node, {
                receipt: d.receipt_no || `Sale ${d.sale_id}`, date: dateTimeText(d.sale_date),
                original: money(d.original_amount), paid: money(d.paid_amount), balance: money(d.balance),
            });
            node.querySelector('a').href = `/sales/${d.sale_id}`;
            node.querySelector('[data-slot="status"]').append(badge(DEBT_STATUS[d.status] || ['neutral', d.status]));
            return node;
        },
    });
    const payments = createListPage({
        root: q('[data-customer-payments]'), endpoint: `customers/${id}/payments`, noun: ['payment', 'payments'], perPage: 10, urlState: false,
        render: (p) => fill(fromTemplate('customer-payment-row'), {
            date: dateTimeText(p.paid_at), method: METHOD_LABELS[p.method] || p.method,
            reference: [p.reference, p.notes].filter(Boolean).join(' · ') || '–', by: p.received_name || '–', amount: money(p.amount),
        }),
    });

    function reloadAll() { loadCustomer(); debts.load(); payments.load(); }

    el.form.addEventListener('ub:api-success', (event) => { render(event.detail.data); toast('Changes saved.', { variant: 'success' }); });
    el.toggleForm?.addEventListener('ub:api-success', (event) => {
        el.toggleDialog.close();
        render(event.detail.data);
        toast(event.detail.data.status === 'active' ? 'Customer activated.' : 'Customer deactivated.', { variant: 'success' });
    });

    // Record a payment: at most what is owed (the server checks it again), cash into the open session.
    if (el.payForm) {
        const note = el.payForm.querySelector('[data-cash-note]');
        const updateNote = () => renderCashNote(note, drawer, el.payForm.elements.payment_method.value, amountNumber(el.payForm.elements.amount), 'in');
        el.payForm.elements.payment_method.addEventListener('change', updateNote);
        bindActionForm(el.payForm, {
            path: () => `customers/${id}/payments`,
            payload: (f) => ({
                amount: amountValue(f.elements.amount), payment_method: f.elements.payment_method.value,
                reference: f.elements.reference.value.trim(), notes: f.elements.notes.value.trim(),
            }),
            explain: (errors) => cashRefusal(errors, 0, 'in'),
            onSuccess: (response) => {
                toast(cents(response.remaining) > 0 ? `Payment recorded. Still owed: ${money(response.remaining)}.` : 'Payment recorded. The customer owes nothing now.', { variant: 'success' });
                reloadAll();
            },
            onLost: reloadAll,
            lostText: 'The answer was lost. The customer has been reloaded: check the payments before recording it again, so it is not recorded twice.',
        });
        el.payOpen.addEventListener('click', async () => {
            resetActionForm(el.payForm);
            el.payOwed.textContent = `Owed now: ${money(customer?.current_debt)}. The payment clears the oldest debts first.`;
            el.payForm.elements.amount.value = String(Number(customer?.current_debt || 0));
            el.payForm.elements.payment_method.value = 'cash';
            note.textContent = '';
            drawer = await cashDrawer(root.dataset.canCash === '1');
            updateNote();
        });
    }

    q('[data-customer-retry]').addEventListener('click', reloadAll);
    if (new URLSearchParams(window.location.search).get('created') === '1') {
        toast('Customer added.', { variant: 'success' });
        window.history.replaceState(null, '', window.location.pathname);
    }
    reloadAll();
}

// ================================================================== statement
const statementRoot = document.querySelector('[data-ub-customer-statement]');
if (statementRoot) initStatement(statementRoot);

function initStatement(root) {
    const id = root.dataset.ubCustomerStatement;
    const show = (selector, visible) => root.querySelectorAll(selector).forEach((el) => { el.hidden = !visible; });
    const form = root.querySelector('[data-statement-form]');
    const params = new URLSearchParams(window.location.search);
    form.elements.from.value = params.get('from') || '';
    form.elements.to.value = params.get('to') || '';
    let printOnce = params.get('print') === '1';

    async function load() {
        const from = form.elements.from.value;
        const to = form.elements.to.value;
        show('[data-invoice-error]', false);
        try {
            const s = await api(`customers/${id}/statement`, { query: { ...(from ? { from } : {}), ...(to ? { to } : {}) } });
            const body = root.querySelector('[data-invoice-body]');
            const c = s.customer;
            fill(body, {
                customer: c.full_name, phone: c.phone || '', address: c.address || '', code: c.customer_code || '–',
                period: from || to ? `${from ? dateText(from) : 'Start'} – ${to ? dateText(to) : 'today'}` : 'Whole history',
                limit: cents(c.credit_limit) > 0 ? money(c.credit_limit) : 'No credit',
                opening: money(s.opening_balance), closing: money(s.closing_balance), owed: money(s.current_debt),
            });
            const lines = (s.ledger || []).map((row) => fill(fromTemplate('statement-line'), {
                date: dateText(row.date), type: methodWords(row.type), ref: row.ref || '',
                debit: cents(row.debit) > 0 ? money(row.debit) : '', credit: cents(row.credit) > 0 ? money(row.credit) : '',
                balance: money(row.balance),
            }));
            if (!lines.length) {
                const tr = document.createElement('tr');
                const td = document.createElement('td');
                td.colSpan = 5;
                td.className = 'ub-muted';
                td.textContent = 'No credit sales or payments in this period.';
                tr.append(td);
                lines.push(tr);
            }
            body.querySelector('[data-statement-lines]').replaceChildren(...lines);
            const mismatch = body.querySelector('[data-statement-mismatch]');
            mismatch.hidden = cents(s.reconciliation_difference) === 0;
            mismatch.textContent = `The debts on record differ from this statement by ${money(s.reconciliation_difference)}. Ask the owner to check the customer's history.`;
            setPageTitle(`Statement ${c.full_name}`);
            body.hidden = false;
            show('[data-invoice-loading]', false);
            if (printOnce) { printOnce = false; window.print(); }
        } catch (e) {
            show('[data-invoice-loading]', false);
            if (!e?.isSessionExpired) show('[data-invoice-error]', true);
        }
    }

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        const url = new URL(window.location.href);
        ['from', 'to'].forEach((name) => { if (form.elements[name].value) url.searchParams.set(name, form.elements[name].value); else url.searchParams.delete(name); });
        url.searchParams.delete('print');
        window.history.replaceState(null, '', url);
        load();
    });
    form.addEventListener('reset', () => { setTimeout(() => form.requestSubmit(), 0); });
    root.querySelector('[data-invoice-print]').addEventListener('click', () => window.print());
    load();
}
