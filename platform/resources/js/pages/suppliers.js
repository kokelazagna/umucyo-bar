// F4a suppliers list and supplier page (D-078/D-079), over the accepted B4 supplier API.
// Totals are the server's sums over non-cancelled purchases; the page shows them as answered.
import { toast } from '../ui/toast';
import { money, number } from '../lib/format';
import { fromTemplate, fill } from '../lib/dom';
import { createListPage, rowActions } from '../lib/list-page';
import { leave } from '../lib/leave';

const STATUS = { active: ['success', 'Active'], inactive: ['neutral', 'Inactive'] };
const PURCHASE_STATUS = { pending: ['warning', 'Draft'], confirmed: ['success', 'Confirmed'], cancelled: ['danger', 'Cancelled'] };

function badge([variant, label]) {
    const span = document.createElement('span');
    span.className = `ub-badge ub-badge--${variant}`;
    span.textContent = label;
    return span;
}
const day = new Intl.DateTimeFormat('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
const dateText = (ymd) => {
    const m = String(ymd || '').match(/^(\d{4})-(\d{2})-(\d{2})/);
    return m ? day.format(new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]))) : '';
};

// ================================================================== list
const list = document.querySelector('[data-ub-suppliers]');
if (list) {
    const page = createListPage({
        root: list, endpoint: 'suppliers', noun: ['supplier', 'suppliers'],
        bulk: { label: (s) => s.name, toggle: (s) => `suppliers/${s.id}/toggle` },
        // The suppliers API has no text search: the list is searched in the page (local mode).
        local: { search: (s) => [s.name, s.business_name, s.phone, s.email, s.address, s.supplier_code].join(' ') },
        render: (s) => {
            const node = fromTemplate('suppliers-row');
            fill(node, {
                name: s.name, business: s.business_name || '', phone: s.phone || '–',
                count: number(s.purchase_count), total: money(s.total_purchased), owed: money(s.outstanding),
            });
            node.querySelector('a').href = `/suppliers/${s.id}`;
            node.querySelector('[data-slot="status"]').append(badge(STATUS[s.status] || ['neutral', s.status]));
            rowActions(node, { name: s.name, view: `/suppliers/${s.id}`, edit: `/suppliers/${s.id}?edit=1` });
            return node;
        },
    });
    document.querySelector('[data-supplier-new-form]')?.addEventListener('ub:api-success', (event) => {
        leave(`/suppliers/${event.detail.data.id}?created=1`, event.target.querySelector('button[type="submit"]'));
    });
    page.load();
}

// ================================================================== supplier page
const root = document.querySelector('[data-ub-supplier]');
if (root) initSupplier(root);

function initSupplier(page) {
    const id = Number(page.dataset.ubSupplier);
    const q = (selector) => document.querySelector(selector);
    const el = {
        body: q('[data-supplier-body]'), error: q('[data-supplier-error]'), status: q('[data-supplier-status]'),
        form: q('[data-supplier-form]'), statusField: q('[data-supplier-status-field]'),
        toggleOpen: q('[data-supplier-toggle-open]'), toggleDialog: q('#supplier-toggle'), toggleForm: q('[data-supplier-toggle-form]'),
        toggleText: q('[data-supplier-toggle-text]'), toggleSubmit: q('[data-supplier-toggle-submit]'),
    };

    function render(supplier) {
        const f = el.form.elements;
        f.name.value = supplier.name || '';
        f.business_name.value = supplier.business_name || '';
        f.phone.value = supplier.phone || '';
        f.email.value = supplier.email || '';
        f.address.value = supplier.address || '';
        el.statusField.value = supplier.status;
        const [variant, label] = STATUS[supplier.status] || ['neutral', supplier.status];
        el.status.className = `ub-badge ub-badge--${variant}`;
        el.status.textContent = label;
        const active = supplier.status === 'active';
        el.toggleOpen.querySelector('span').textContent = active ? 'Deactivate' : 'Activate';
        el.toggleDialog.querySelector('h2').textContent = active ? 'Deactivate supplier' : 'Activate supplier';
        el.toggleText.textContent = active
            ? `${supplier.name} will no longer be offered for new purchases. Past purchases and balances stay unchanged.`
            : `${supplier.name} can be chosen for new purchases again.`;
        el.toggleSubmit.querySelector('span').textContent = active ? 'Deactivate' : 'Activate';
        el.form.removeAttribute('aria-busy');
    }

    // Purchases: all of this supplier's purchases are loaded once (GET suppliers/{id}/history, 100 a
    // request), then reference search, status, dates and paging run in the page (list helper, local mode).
    // The same answer carries the details and the totals.
    let editFocus = new URLSearchParams(window.location.search).get('edit') === '1';
    const purchases = createListPage({
        root: q('[data-supplier-purchases-list]'), endpoint: `suppliers/${id}/history`, noun: ['purchase', 'purchases'],
        rows: (response) => response.purchases,
        local: {
            search: (p) => p.reference_no,
            match: (p, f) => (!f.status || p.status === f.status)
                && (!f.from || String(p.purchase_date).slice(0, 10) >= f.from)
                && (!f.to || String(p.purchase_date).slice(0, 10) <= f.to),
        },
        render: (p) => {
            const node = fromTemplate('supplier-purchase-row');
            fill(node, {
                reference: p.reference_no, date: dateText(p.purchase_date), total: money(p.total_cost),
                paid: money(p.amount_paid), balance: money(p.balance),
            });
            node.querySelector('[data-slot="status"]').append(badge(PURCHASE_STATUS[p.status] || ['neutral', p.status]));
            const link = node.querySelector('[data-field="reference"]');
            if (link?.tagName === 'A') link.href = `/purchases/${p.id}`;
            rowActions(node, { name: p.reference_no, view: `/purchases/${p.id}` });
            return node;
        },
        onLoaded: (response) => {
            el.error.hidden = true;
            render(response.supplier);
            Object.entries(response.summary).forEach(([key, value]) => {
                const target = page.querySelector(`[data-supplier-sum="${key}"]`);
                if (target) target.textContent = key === 'purchase_count' ? number(value) : money(value);
            });
            el.body.hidden = false;
            // Edit from the suppliers list (?edit=1): bring the details form into view, focused.
            if (editFocus) {
                editFocus = false;
                el.form.scrollIntoView({ block: 'start' });
                el.form.elements.name.focus({ preventScroll: true });
            }
        },
        onError: () => { el.body.hidden = true; el.error.hidden = false; },
    });

    el.form.addEventListener('ub:api-success', (event) => { render(event.detail.data); toast('Changes saved.', { variant: 'success' }); });
    el.toggleForm.addEventListener('ub:api-success', (event) => {
        el.toggleDialog.close();
        render(event.detail.data);
        toast(event.detail.data.status === 'active' ? 'Supplier activated.' : 'Supplier deactivated.', { variant: 'success' });
    });
    q('[data-supplier-retry]').addEventListener('click', () => purchases.load());
    if (new URLSearchParams(window.location.search).get('created') === '1') {
        toast('Supplier added.', { variant: 'success' });
        window.history.replaceState(null, '', window.location.pathname);
    }
    purchases.load();
}
