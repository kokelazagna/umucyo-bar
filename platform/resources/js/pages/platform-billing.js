// D-115 step C: billing records kept by hand (platform console). The Billing list with its figures, the New
// invoice dialog, the invoice page (record a payment, void) and the print button. The server computes every
// amount and applies every rule; the total in the dialog is only a preview. No money passes through the app.
import { api } from '../api';
import { toast } from '../ui/toast';
import { number, money, dateText, dateTimeText } from '../lib/format';
import { setPageTitle } from '../lib/page-title';
import { fromTemplate, fill } from '../lib/dom';
import { createListPage } from '../lib/list-page';
import { leave } from '../lib/leave';

const METHOD = { cash: 'Cash', mobile_money: 'Mobile Money', bank: 'Bank transfer', card: 'Card' };

function badge(variant, label) {
    const span = document.createElement('span');
    span.className = `ub-badge ub-badge--${variant}`;
    span.textContent = label;
    return span;
}

/** Invoice status as a badge: overdue is an unpaid invoice past its due date. */
function statusBadge(i) {
    if (i.status === 'void') return badge('neutral', 'Void');
    if (i.status === 'paid') return badge('success', 'Paid');
    return i.overdue ? badge('danger', 'Overdue') : badge('warning', 'Unpaid');
}

function link(href, text) {
    const a = document.createElement('a');
    a.className = 'ub-link';
    a.href = href;
    a.textContent = text;
    return a;
}

/** The four billing figures: outstanding and overdue now, invoiced and collected in the period. */
function showFigures(root, r) {
    const stat = (key, value, note) => {
        root.querySelector(`[data-billing-stat="${key}"]`).textContent = value;
        root.querySelector(`[data-billing-note="${key}"]`).textContent = note;
    };
    const s = r.summary;
    const n = (count, one, many) => `${number(count)} ${count === 1 ? one : many}`;
    const period = `${dateText(r.period.from)} – ${dateText(r.period.to)}`;
    stat('outstanding', money(s.outstanding.amount), n(s.outstanding.invoices, 'unpaid invoice', 'unpaid invoices'));
    stat('overdue', money(s.overdue.amount), n(s.overdue.invoices, 'invoice past its due date', 'invoices past their due date'));
    stat('invoiced', money(s.invoiced.amount), `${n(s.invoiced.invoices, 'invoice', 'invoices')} · ${period}`);
    stat('collected', money(s.collected.amount), `${n(s.collected.payments, 'payment', 'payments')} · ${period}`);
}

// ============================================================== Billing list
const billingRoot = document.querySelector('[data-platform-billing]');
if (billingRoot) {
    createListPage({
        root: billingRoot, endpoint: 'platform/invoices', noun: ['invoice', 'invoices'], perPage: 25,
        render: (i) => {
            const node = fromTemplate('invoice-row');
            fill(node, {
                number: i.number, issued: dateText(i.issue_date), due: dateText(i.due_date),
                total: money(i.total), balance: i.status === 'void' ? '–' : money(i.balance),
            });
            node.querySelector('[data-field="number"]').href = `/platform/billing/invoices/${i.id}`;
            node.querySelector('[data-slot="organization"]').append(link(`/platform/organizations/${i.organization_id}`, i.organization_name || `#${i.organization_id}`));
            node.querySelector('[data-slot="status"]').append(statusBadge(i));
            return node;
        },
        onLoaded: (r) => showFigures(billingRoot, r),
    }).load();
}

// ============================================================== Overview: the billing figures
const overviewBilling = document.querySelector('[data-overview-billing]');
if (overviewBilling) {
    const period = document.querySelector('[data-overview-period]');
    let latest = 0;
    const loadFigures = async () => {
        const mine = ++latest;
        const query = new URLSearchParams({ ...Object.fromEntries(new FormData(period)), per_page: '1' });
        try {
            const r = await api(`platform/invoices?${query}`);
            if (mine === latest) showFigures(overviewBilling, r);
        } catch (e) {
            if (mine !== latest || e?.isSessionExpired) return;
            overviewBilling.querySelectorAll('[data-billing-stat]').forEach((el) => { el.textContent = '–'; });
            overviewBilling.querySelectorAll('[data-billing-note]').forEach((el) => { el.textContent = 'Could not be loaded'; });
        }
    };
    period.addEventListener('change', loadFigures);
    document.querySelector('[data-overview-retry]')?.addEventListener('click', loadFigures);
    loadFigures();
}

// ============================================================== New invoice dialog
const newDialog = document.getElementById('invoice-new');
if (newDialog) {
    const form = newDialog.querySelector('[data-invoice-form]');
    const orgSelect = form.elements.organization_id;
    const planSelect = form.elements.plan_id;
    const preview = form.querySelector('[data-invoice-preview]');
    let plans = [];
    let loaded = false;

    const option = (value, text) => {
        const o = document.createElement('option');
        o.value = String(value);
        o.textContent = text;
        return o;
    };

    async function loadChoices() {
        if (loaded) return;
        const [orgs, planList] = await Promise.all([api('platform/organizations?per_page=100'), api('platform/plans')]);
        orgs.data.forEach((o) => orgSelect.append(option(o.id, `${o.name}${o.status === 'suspended' ? ' (suspended)' : ''}`)));
        plans = planList.data.filter((p) => p.status === 'active' && (p.price_monthly !== null || p.price_yearly !== null));
        plans.forEach((p) => planSelect.append(option(p.id, `${p.name} · ${p.price_monthly !== null ? `${money(p.price_monthly)}/month` : ''}${p.price_monthly !== null && p.price_yearly !== null ? ', ' : ''}${p.price_yearly !== null ? `${money(p.price_yearly)}/year` : ''}`)));
        loaded = true;
    }

    function updatePreview() {
        const plan = plans.find((p) => String(p.id) === planSelect.value);
        const price = plan ? (form.elements.period.value === 'year' ? plan.price_yearly : plan.price_monthly) : 0;
        const setup = form.elements.setup_fee.checked ? Number(form.dataset.setupFee) : 0;
        preview.textContent = plan && price === null ? 'This plan has no price for that period' : money((price || 0) + setup);
    }

    async function open(orgId) {
        form.reset();
        try {
            await loadChoices();
        } catch (e) {
            if (!e?.isSessionExpired) toast('The organizations and plans could not be loaded.', { variant: 'danger' });
            return;
        }
        if (orgId) {
            if (![...orgSelect.options].some((o) => o.value === String(orgId))) {
                const org = (await api(`platform/organizations/${orgId}`)).data;
                orgSelect.append(option(org.id, org.name));
            }
            orgSelect.value = String(orgId);
        }
        updatePreview();
    }

    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-invoice-new]');
        if (trigger) open(trigger.dataset.organizationId || null);
    });
    form.addEventListener('change', updatePreview);
    form.addEventListener('ub:api-success', (event) => {
        newDialog.close();
        toast(`Invoice ${event.detail.data.number} issued.`, { variant: 'success' });
        leave(`/platform/billing/invoices/${event.detail.data.id}`, event.target.querySelector('button[type="submit"]'));
    });
    // ?new=ORG opens the dialog for that organization (link from the organization page).
    const wanted = new URLSearchParams(window.location.search).get('new');
    if (wanted && /^\d+$/.test(wanted)) {
        newDialog.showModal?.();
        open(wanted);
    }
}

// ============================================================== Invoice page
const invoiceRoot = document.querySelector('[data-platform-invoice]');
if (invoiceRoot) {
    const id = invoiceRoot.dataset.invoiceId;
    const q = (s) => invoiceRoot.querySelector(s);
    const payForm = document.querySelector('[data-pay-form]');
    const voidForm = document.querySelector('[data-void-form]');
    const paymentVoidForm = document.querySelector('[data-payment-void-form]');
    payForm.dataset.ubApi = `POST platform/invoices/${id}/payments`;
    voidForm.dataset.ubApi = `POST platform/invoices/${id}/void`;
    const payOpen = document.querySelector('[data-invoice-pay-open]');
    const voidOpen = document.querySelector('[data-invoice-void-open]');

    const cell = (content, className = '') => {
        const td = document.createElement('td');
        if (className) td.className = className;
        td.append(content);
        return td;
    };

    function render(inv) {
        const heading = invoiceRoot.querySelector('.ub-page-header h1, h1');
        if (heading) {
            heading.replaceChildren(document.createTextNode(`Invoice ${inv.number} `), statusBadge(inv));
        }
        setPageTitle(`Invoice ${inv.number}`);
        q('[data-invoice-lines]').replaceChildren(...inv.lines.map((l) => {
            const tr = document.createElement('tr');
            tr.append(cell(l.description), cell(number(l.quantity), 'ub-num'), cell(money(l.unit_price), 'ub-num ub-nowrap'), cell(money(l.amount), 'ub-num ub-nowrap'));
            return tr;
        }));
        q('[data-invoice-total]').textContent = money(inv.total);
        q('[data-invoice-paid]').textContent = money(inv.paid);
        q('[data-invoice-balance]').textContent = inv.status === 'void' ? '–' : money(inv.balance);
        q('[data-invoice-vat]').textContent = `Amounts in RWF. ${inv.vat_note}`;

        const payments = q('[data-invoice-payments]');
        if (!inv.payments.length) {
            const tr = document.createElement('tr');
            const td = cell('No payment recorded yet.', 'ub-muted');
            td.colSpan = 6;
            tr.append(td);
            payments.replaceChildren(tr);
        } else {
            payments.replaceChildren(...inv.payments.map((p) => {
                const tr = document.createElement('tr');
                const actions = document.createElement('td');
                actions.className = 'ub-table__actions';
                if (p.status === 'recorded') {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'ub-button ub-button--sm ub-button--tertiary';
                    button.textContent = 'Void';
                    button.setAttribute('aria-label', `Void the payment of ${money(p.amount)} on ${dateText(p.paid_on)}`);
                    button.addEventListener('click', () => {
                        paymentVoidForm.reset();
                        paymentVoidForm.dataset.ubApi = `POST platform/invoice-payments/${p.id}/void`;
                        document.getElementById('payment-void').showModal();
                    });
                    actions.append(button);
                }
                const status = p.status === 'void' ? badge('neutral', 'Void') : badge('success', 'Recorded');
                if (p.status === 'void' && p.void_reason) status.title = p.void_reason;
                tr.append(cell(dateText(p.paid_on), 'ub-nowrap'), cell(METHOD[p.method] || p.method), cell(p.reference || '–', 'ub-hide-narrow'),
                    cell(money(p.amount), 'ub-num ub-nowrap'), cell(status), actions);
                return tr;
            }));
        }

        const details = q('[data-invoice-details]');
        const rows = [
            ['Organization', link(`/platform/organizations/${inv.organization.id}`, inv.organization.name)],
            ['Issued', dateText(inv.issue_date)],
            ['Due', dateText(inv.due_date)],
            ['Period', inv.period_start ? `${dateText(inv.period_start)} – ${dateText(inv.period_end)}` : '–'],
            ['Issued by', inv.issued_by || '–'],
        ];
        if (inv.notes) rows.push(['Note', inv.notes]);
        if (inv.status === 'void') rows.push(['Voided', `${inv.voided_at ? dateTimeText(inv.voided_at) : ''} · ${inv.void_reason || ''}`]);
        details.replaceChildren(...rows.flatMap(([term, value]) => {
            const dt = document.createElement('dt');
            dt.textContent = term;
            const dd = document.createElement('dd');
            dd.append(value);
            return [dt, dd];
        }));

        payOpen.hidden = inv.status !== 'issued';
        voidOpen.hidden = inv.status !== 'issued' || inv.payments.some((p) => p.status === 'recorded');
        payForm.elements.amount.value = inv.balance > 0 ? String(inv.balance) : '';
        payForm.elements.amount.max = String(inv.balance);
        q('[data-invoice-body]').removeAttribute('aria-busy');
    }

    async function load() {
        q('[data-invoice-error]').hidden = true;
        try {
            render((await api(`platform/invoices/${id}`)).data);
        } catch (e) {
            if (e?.isSessionExpired) return;
            q('[data-invoice-error]').hidden = false;
        }
    }

    payForm.addEventListener('ub:api-success', (event) => {
        document.getElementById('invoice-pay').close();
        const inv = event.detail.data;
        const renewed = inv.period_start ? ' and the subscription is renewed' : '';
        toast(inv.status === 'paid' ? `Payment recorded. Invoice ${inv.number} is paid${renewed}.` : 'Payment recorded.', { variant: 'success' });
        render(inv);
    });
    voidForm.addEventListener('ub:api-success', (event) => {
        document.getElementById('invoice-void').close();
        toast(`Invoice ${event.detail.data.number} voided.`, { variant: 'success' });
        render(event.detail.data);
    });
    paymentVoidForm.addEventListener('ub:api-success', (event) => {
        document.getElementById('payment-void').close();
        toast('Payment voided. Check the subscription on the organization page.', { variant: 'success' });
        render(event.detail.data);
    });
    q('[data-invoice-retry]')?.addEventListener('click', load);
    load();
}

// ============================================================== Organization page: its invoices
const orgInvoices = document.querySelector('[data-org-invoices]');
if (orgInvoices) {
    const body = orgInvoices.querySelector('[data-org-invoices-body]');
    (async () => {
        try {
            const r = await api(`platform/invoices?organization_id=${orgInvoices.dataset.orgInvoices}&per_page=10`);
            if (!r.data.length) {
                const tr = document.createElement('tr');
                const td = document.createElement('td');
                td.colSpan = 4;
                td.className = 'ub-muted';
                td.textContent = 'No invoice yet.';
                tr.append(td);
                body.replaceChildren(tr);
            } else {
                body.replaceChildren(...r.data.map((i) => {
                    const tr = document.createElement('tr');
                    const cells = [link(`/platform/billing/invoices/${i.id}`, i.number), dateText(i.due_date), i.status === 'void' ? '–' : money(i.balance), statusBadge(i)];
                    cells.forEach((content, n) => {
                        const td = document.createElement('td');
                        td.className = n === 2 ? 'ub-num ub-nowrap' : 'ub-nowrap';
                        td.append(content);
                        tr.append(td);
                    });
                    return tr;
                }));
            }
            orgInvoices.querySelector('[data-org-invoices-summary]').textContent = `Outstanding ${money(r.summary.outstanding.amount)}${r.summary.overdue.invoices ? `, of which ${money(r.summary.overdue.amount)} overdue` : ''}.`;
        } catch (e) {
            if (!e?.isSessionExpired) body.replaceChildren();
        }
    })();
}

// ============================================================== Print
document.querySelector('[data-print-now]')?.addEventListener('click', () => window.print());
