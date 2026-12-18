// Payment panel shared by the POS checkout (F2a) and the tab settlement (F2b): payment rows
// (cash, Mobile Money, card, bank, split), the first row following the amount due, references for
// non-cash methods, the debtor (asked for only while part stays unpaid, D-071) and the manager
// credit-limit override. Markup: resources/views/pos/partials/payment.blade.php and templates.
// Amounts are a preview in whole cents; the server decides and records the figures.
import { api } from '../api';
import { isOnline } from '../offline';
import { toast } from '../ui/toast';
import { money, cents } from './format';
import { fromTemplate, fill, uid, debounce } from './dom';

/**
 * @param {object} options
 * @param {() => number} options.due            amount due now, in cents
 * @param {() => boolean} options.active        whether anything is being paid (lines or a balance)
 * @param {(rest: number, customer: object|null) => string} options.unpaidText
 * @param {() => void} options.onChange         any change of payments or customer (new idempotency key)
 */
export function createPaymentPanel({ due, active, unpaidText, onChange }) {
    const q = (selector) => document.querySelector(selector);
    const el = {
        payments: q('[data-pos-payments]'), addPayment: q('[data-pos-add-payment]'), balance: q('[data-pos-balance]'),
        overrideBox: q('[data-pos-override-box]'), override: q('[data-pos-override]'),
        customerBox: q('[data-pos-customer]'), customerQ: q('[data-pos-customer-q]'), customerResults: q('[data-pos-customer-results]'),
        picked: q('[data-pos-customer-picked]'),
    };
    let customer = null; // only used while part of the amount stays unpaid

    const rows = () => [...el.payments.querySelectorAll('.ub-pay-row')];

    function paid() {
        return rows().reduce((sum, row) => {
            const value = row.querySelector('[data-pos-pay-amount]').value.trim();
            const c = value === '' ? 0 : cents(value);
            return sum + (Number.isFinite(c) ? c : 0);
        }, 0);
    }

    function addRow(amountCents, auto) {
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

    // The first payment follows the amount due until the cashier types an amount.
    function followDue() {
        const first = rows()[0];
        if (!first || first.dataset.auto !== '1') return;
        const others = rows().slice(1).reduce((sum, row) => sum + (cents(row.querySelector('[data-pos-pay-amount]').value) || 0), 0);
        const value = Math.max(0, due() - others);
        first.querySelector('[data-pos-pay-amount]').value = value > 0 ? String(value / 100) : '';
    }

    const toggleReference = (row) => {
        row.querySelector('[data-pos-ref-field]').hidden = row.querySelector('[data-pos-pay-method]').value === 'cash';
    };

    function renderBalance() {
        const rest = due() - paid();
        let text = '';
        let mode = '';
        if (!active()) text = '';
        else if (rest === 0) text = 'Paid in full.';
        else if (rest > 0) { mode = 'credit'; text = unpaidText(rest, customer); }
        else { mode = 'over'; text = `Payments are ${money(-rest / 100)} more than the amount due. Correct the amounts.`; }
        el.balance.textContent = text;
        el.balance.dataset.state = mode;

        // The customer section exists only while part stays unpaid (D-071).
        const owing = mode === 'credit' && isOnline(); // F7: credit needs the connection
        if (el.customerBox.hidden === owing) {
            el.customerBox.hidden = !owing;
            if (owing && el.customerQ && !customer) searchCustomers(el.customerQ.value.trim());
        }
        if (el.overrideBox) {
            const over = customer && rest > 0 && cents(customer.current_debt) + rest > cents(customer.credit_limit);
            el.overrideBox.hidden = !over;
            if (el.overrideBox.hidden) el.override.checked = false;
        }
    }

    function render() {
        followDue();
        renderBalance();
    }

    const changed = () => { onChange(); };

    el.addPayment.addEventListener('click', () => {
        rows()[0].dataset.auto = '0';
        const row = addRow(Math.max(0, due() - paid()), false);
        row.querySelector('[data-pos-pay-method]').value = 'mobile_money';
        toggleReference(row);
        render();
        changed();
        row.querySelector('[data-pos-pay-amount]').focus();
    });
    el.payments.addEventListener('input', (event) => {
        const row = event.target.closest('.ub-pay-row');
        if (event.target.matches('[data-pos-pay-amount]')) row.dataset.auto = '0';
        renderBalance();
        changed();
    });
    el.payments.addEventListener('change', (event) => {
        if (event.target.matches('[data-pos-pay-method]')) toggleReference(event.target.closest('.ub-pay-row'));
        changed();
    });
    el.payments.addEventListener('click', (event) => {
        if (!event.target.closest('[data-pos-pay-remove]')) return;
        event.target.closest('.ub-pay-row').remove();
        if (!rows().length) addRow(0, true);
        render();
        changed();
        el.addPayment.focus();
    });

    // ------------------------------------------------------------ debtor
    async function searchCustomers(text) {
        if (!el.customerResults) return;
        try {
            const response = await api('customers', { query: { q: text, status: 'active', per_page: 8 } });
            el.customerResults.replaceChildren(...response.data.map((c) => {
                const node = fromTemplate('pos-customer-option');
                fill(node, { name: c.full_name, meta: `${c.phone || c.customer_code || ''} · debt ${money(c.current_debt)}` });
                node.querySelector('button').addEventListener('click', () => pick(c));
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
    }
    const searchSoon = debounce(searchCustomers, 250);
    el.customerQ?.addEventListener('input', () => searchSoon(el.customerQ.value.trim()));

    function pick(c) {
        customer = c;
        fill(el.picked, { name: c.full_name, credit: `Debt ${money(c.current_debt)} · limit ${money(c.credit_limit)}` });
        el.picked.hidden = false;
        el.customerQ.closest('.ub-field').hidden = true;
        el.customerResults.replaceChildren();
        renderBalance();
        changed();
        el.picked.querySelector('[data-pos-customer-change]').focus();
    }
    q('[data-pos-customer-change]')?.addEventListener('click', () => {
        customer = null;
        el.picked.hidden = true;
        el.customerQ.closest('.ub-field').hidden = false;
        el.customerQ.value = '';
        searchCustomers('');
        renderBalance();
        changed();
        el.customerQ.focus();
    });

    function reset() {
        customer = null;
        el.payments.replaceChildren();
        addRow(0, true);
        if (el.override) el.override.checked = false;
        if (el.picked) { el.picked.hidden = true; el.customerQ.closest('.ub-field').hidden = false; el.customerQ.value = ''; }
        render();
    }

    /** Payments, the debtor (only while something stays unpaid) and the override, as the API expects them. */
    function payload() {
        const owing = due() > paid();
        return {
            payments: rows().map((row) => ({
                method: row.querySelector('[data-pos-pay-method]').value,
                amount: row.querySelector('[data-pos-pay-amount]').value.trim().replace(/,/g, ''),
                reference: row.querySelector('[data-pos-ref-field]').hidden ? '' : row.querySelector('[data-pos-pay-ref]').value.trim(),
            })).filter((p) => p.amount !== ''),
            customer_id: owing ? (customer?.id ?? '') : '', // fully paid = walk-in
            customer_other: '',
            override_limit: !!el.override?.checked,
        };
    }

    addRow(0, true);

    return {
        render,
        renderBalance,
        reset,
        payload,
        paid,
        customer: () => customer,
        fields: { customer_id: el.customerQ },
    };
}
