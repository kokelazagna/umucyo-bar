// F2a sales pages: history list, sale detail and printable receipt. Read only, from GET sales and
// GET sales/{id}; cancelling uses the api-form on the detail page. Figures are shown as the server saved them.
import { api } from '../api';
import { money, number, dateTimeText, METHOD_LABELS } from '../lib/format';
import { fromTemplate, fill } from '../lib/dom';
import { createListPage, rowActions } from '../lib/list-page';
import { initTableSearch } from '../lib/table-search';

// Search inside the detail tables (items, payments): filtered in the page as the rows load.
document.querySelectorAll('[data-table-filter]').forEach(initTableSearch);

const STATUS = { completed: ['success', 'Completed'], cancelled: ['danger', 'Cancelled'], open: ['warning', 'Open tab'] };

function statusBadge(status) {
    const [variant, label] = STATUS[status] || ['neutral', status];
    const span = document.createElement('span');
    span.className = `ub-badge ub-badge--${variant}`;
    span.textContent = label;
    return span;
}

// ------------------------------------------------------------------ list
const list = document.querySelector('[data-ub-sales]');
if (list) initList(list);

function initList(root) {
    // Filters (receipt number while typing, status, dates), page and rows per page live in the URL.
    createListPage({ root, endpoint: 'sales', noun: ['sale', 'sales'], render: row }).load();

    function row(sale) {
        const node = fromTemplate('sales-row');
        fill(node, {
            receipt: sale.receipt_no,
            date: dateTimeText(sale.sale_date),
            // D-071: a customer only matters while the sale is (partly) on credit.
            customer: Number(sale.credit_amount) > 0 ? (sale.customer_name || '') : '',
            seller: sale.seller_name || '',
            total: money(sale.total_amount),
            credit: Number(sale.credit_amount) > 0 ? money(sale.credit_amount) : '–',
        });
        node.querySelector('a').href = `/sales/${sale.id}`;
        node.querySelector('[data-slot="status"]').append(statusBadge(sale.status));
        rowActions(node, { name: `sale ${sale.receipt_no}`, view: `/sales/${sale.id}` });
        const receipt = node.querySelector('[data-row-receipt]');
        receipt.href = `/sales/${sale.id}/receipt`;
        receipt.setAttribute('aria-label', `Receipt of sale ${sale.receipt_no}`);
        return node;
    }
}

// ------------------------------------------------------------------ detail
const detail = document.querySelector('[data-ub-sale]');
if (detail) initDetail(detail);

function initDetail(root) {
    const id = root.dataset.ubSale;
    const loading = root.querySelector('[data-sale-loading]');
    const error = root.querySelector('[data-sale-error]');
    const content = root.querySelector('[data-sale-body]');

    async function load() {
        error.hidden = true;
        loading.hidden = false;
        try {
            const { data: sale } = await api(`sales/${id}`);
            render(sale);
            content.hidden = false;
        } catch (e) {
            if (!e?.isSessionExpired) error.hidden = false;
        } finally {
            loading.hidden = true;
        }
    }

    function render(sale) {
        fill(content, {
            subtotal: money(sale.subtotal),
            discount: Number(sale.discount) > 0 ? `− ${money(sale.discount)}` : money(0),
            total: money(sale.total_amount),
            paid: money(sale.amount_paid),
            credit: money(sale.credit_amount),
            date: dateTimeText(sale.sale_date),
            offline: dateTimeText(sale.made_offline_at),
            seller: sale.seller_name || '',
            customer: sale.customer_name ? `${sale.customer_name}${sale.customer_phone ? ` · ${sale.customer_phone}` : ''}` : '',
        });
        content.querySelector('[data-slot="status"]').replaceChildren(statusBadge(sale.status));
        // D-071: the customer (debtor) shows only when part of the sale is on credit.
        content.querySelectorAll('[data-sale-customer]').forEach((el) => { el.hidden = !(Number(sale.credit_amount) > 0 && sale.customer_name); });
        content.querySelectorAll('[data-sale-offline]').forEach((el) => { el.hidden = !sale.made_offline_at; });
        const cancelled = content.querySelector('[data-sale-cancelled]');
        cancelled.hidden = sale.status !== 'cancelled';
        if (sale.status === 'cancelled') {
            fill(cancelled, { cancelled: `${dateTimeText(sale.cancelled_at)} by ${sale.cancelled_name || 'a manager'}: ${sale.cancel_reason || ''}` });
        }
        content.querySelector('[data-sale-lines] tbody').replaceChildren(...sale.items.map((item) => fill(fromTemplate('sale-line'), {
            name: item.product_name,
            unit: item.unit_name,
            qty: number(item.quantity),
            price: money(item.unit_price),
            amount: money(item.subtotal),
        })));
        content.querySelector('[data-sale-payments] tbody').replaceChildren(...sale.payments.map((p) => fill(fromTemplate('sale-payment'), {
            method: METHOD_LABELS[p.method] || p.method,
            reference: p.reference || '–',
            time: dateTimeText(p.paid_at),
            amount: money(p.amount),
        })));
        content.querySelector('[data-sale-payments]').closest('.ub-table-wrap').hidden = sale.payments.length === 0;
        content.querySelector('[data-sale-no-payments]').hidden = sale.payments.length > 0;
    }

    root.querySelector('[data-sale-retry]').addEventListener('click', load);
    load();
}

// ------------------------------------------------------------------ receipt
const receipt = document.querySelector('[data-ub-receipt]');
if (receipt) initReceipt(receipt);

async function initReceipt(root) {
    const show = (selector, visible) => { root.querySelector(selector).hidden = !visible; };
    root.querySelector('[data-receipt-print]').addEventListener('click', () => window.print());
    try {
        const { data: sale } = await api(`sales/${root.dataset.ubReceipt}`);
        const body = root.querySelector('[data-receipt-body]');
        fill(body, {
            receipt: sale.receipt_no,
            date: dateTimeText(sale.sale_date),
            offline: dateTimeText(sale.made_offline_at),
            seller: sale.seller_name || '',
            customer: sale.customer_name || '',
            subtotal: money(sale.subtotal),
            discount: `− ${money(sale.discount)}`,
            total: money(sale.total_amount),
            paid: money(sale.amount_paid),
            credit: money(sale.credit_amount),
        });
        show('[data-receipt-customer]', !!sale.customer_name && Number(sale.credit_amount) > 0);
        show('[data-receipt-offline]', !!sale.made_offline_at);
        show('[data-receipt-discount]', Number(sale.discount) > 0);
        show('[data-receipt-credit]', Number(sale.credit_amount) > 0);
        show('[data-receipt-cancelled]', sale.status === 'cancelled');
        body.querySelector('[data-receipt-lines]').replaceChildren(...sale.items.map((item) => fill(fromTemplate('receipt-line'), {
            name: item.product_name,
            detail: `${number(item.quantity)} ${item.unit_name} × ${money(item.unit_price)}`,
            amount: money(item.subtotal),
        })));
        body.querySelector('[data-receipt-payments]').replaceChildren(...sale.payments.map((p) => {
            const div = document.createElement('div');
            const dt = document.createElement('span');
            const dd = document.createElement('span');
            dt.textContent = `${METHOD_LABELS[p.method] || p.method}${p.reference ? ` (${p.reference})` : ''}`;
            dd.textContent = money(p.amount);
            div.append(dt, dd);
            return div;
        }));
        body.hidden = false;
        show('[data-receipt-loading]', false);
        if (new URLSearchParams(window.location.search).get('print') === '1') window.print();
    } catch (e) {
        show('[data-receipt-loading]', false);
        if (!e?.isSessionExpired) show('[data-receipt-error]', true);
    }
}
