// D-108 step A: the platform console pages over the accepted platform API (B11, B13): plans, platform
// admins and the platform audit log. SUPER_ADMIN only; the server authorizes the platform guard again on
// every read and write, and these pages only show what it answered.
import { api } from '../api';
import { toast } from '../ui/toast';
import { number, dateTimeText, dateText } from '../lib/format';
import { fromTemplate, fill } from '../lib/dom';
import { createListPage } from '../lib/list-page';
import { renderBarChart } from '../lib/bar-chart';

function badge(variant, label) {
    const span = document.createElement('span');
    span.className = `ub-badge ub-badge--${variant}`;
    span.textContent = label;
    return span;
}

function message(tbody, columns, text) {
    const tr = document.createElement('tr');
    const td = document.createElement('td');
    td.colSpan = columns;
    td.className = 'ub-muted';
    td.textContent = text;
    tr.append(td);
    tbody.replaceChildren(tr);
}

// ============================================================== plans
const plansRoot = document.querySelector('[data-platform-plans]');
if (plansRoot) initPlans(plansRoot);

function initPlans(root) {
    const body = root.querySelector('[data-plans-body]');
    const empty = root.querySelector('[data-plans-empty]');
    const error = root.querySelector('[data-plans-error]');
    const dialog = document.getElementById('plan-dialog');
    const form = dialog.querySelector('[data-plan-form]');
    const title = dialog.querySelector('.ub-card__title, h2');
    let plans = [];
    let editing = null;

    async function load() {
        error.hidden = true;
        try {
            plans = (await api('platform/plans')).data;
            empty.hidden = plans.length > 0;
            body.replaceChildren(...plans.map((p) => {
                const node = fromTemplate('plan-row');
                fill(node, {
                    name: p.name, code: p.code,
                    users: p.max_users ? number(p.max_users) : 'No limit',
                    outlets: p.max_locations ? number(p.max_locations) : 'No limit',
                    organizations: number(p.organizations),
                });
                node.querySelector('[data-slot="status"]').append(p.status === 'active' ? badge('success', 'Active') : badge('neutral', 'Retired'));
                const edit = node.querySelector('[data-plan-edit]');
                edit.dataset.planId = String(p.id);
                edit.setAttribute('aria-label', `Edit ${p.name}`);
                return node;
            }));
            if (!plans.length) body.replaceChildren();
        } catch (e) {
            if (e?.isSessionExpired) return;
            body.replaceChildren();
            error.hidden = false;
        }
    }

    function open(plan) {
        editing = plan;
        form.reset();
        form.dataset.ubApi = plan ? `PUT platform/plans/${plan.id}` : 'POST platform/plans';
        if (title) title.textContent = plan ? `Edit ${plan.name}` : 'New plan';
        const code = form.elements.code;
        code.value = plan?.code ?? '';
        code.readOnly = !!plan;
        code.closest('.ub-field').hidden = !!plan; // the code is fixed once created
        form.elements.name.value = plan?.name ?? '';
        form.elements.max_users.value = plan?.max_users ?? '';
        form.elements.max_locations.value = plan?.max_locations ?? '';
        form.querySelector('[data-plan-status-field]').hidden = !plan;
        form.elements.status.disabled = !plan; // POST takes no status
        form.elements.status.value = plan?.status ?? 'active';
    }

    root.ownerDocument.addEventListener('click', (event) => {
        if (event.target.closest('[data-plan-new]')) open(null);
        const edit = event.target.closest('[data-plan-edit]');
        if (edit) open(plans.find((p) => String(p.id) === edit.dataset.planId) || null);
    });
    form.addEventListener('ub:api-success', (event) => {
        dialog.close();
        toast(`${event.detail.data.name} ${editing ? 'saved' : 'added'}.`, { variant: 'success' });
        load();
    });
    root.querySelector('[data-plans-retry]')?.addEventListener('click', load);
    load();
}

// ============================================================== platform admins
const adminsRoot = document.querySelector('[data-platform-admins]');
if (adminsRoot) initAdmins(adminsRoot);

function initAdmins(root) {
    const me = Number(root.dataset.me);
    const body = root.querySelector('[data-admins-body]');
    const error = root.querySelector('[data-admins-error]');
    const toggleDialog = document.getElementById('admin-toggle');
    const toggleForm = toggleDialog.querySelector('[data-admin-toggle-form]');
    const toggleTitle = toggleDialog.querySelector('.ub-card__title, h2');
    const toggleText = toggleDialog.querySelector('[data-admin-toggle-text]');
    const toggleSubmit = toggleDialog.querySelector('[data-admin-toggle-submit]');
    let admins = [];

    async function load() {
        error.hidden = true;
        try {
            admins = (await api('platform/admins')).data;
            const activeCount = admins.filter((a) => a.status === 'active').length;
            body.replaceChildren(...admins.map((a) => {
                const node = fromTemplate('admin-row');
                const active = a.status === 'active';
                fill(node, {
                    name: a.full_name + (a.id === me ? ' (you)' : ''), username: `@${a.username}`, email: a.email,
                    last: a.last_login_at ? dateTimeText(a.last_login_at) : 'Never',
                });
                node.querySelector('[data-slot="status"]').append(active ? badge('success', 'Active') : badge('neutral', 'Disabled'));
                const toggle = node.querySelector('[data-admin-toggle]');
                // The API refuses disabling yourself and the last active admin; the button says so first.
                const locked = active && (a.id === me || activeCount <= 1);
                toggle.hidden = locked;
                toggle.dataset.adminId = String(a.id);
                toggle.setAttribute('data-ub-open', 'admin-toggle');
                toggle.setAttribute('aria-label', `${active ? 'Disable' : 'Enable'} ${a.full_name}`);
                toggle.title = active ? 'Disable' : 'Enable';
                toggle.querySelector('use')?.setAttribute('href', `#i-${active ? 'ban' : 'circle-check'}`);
                toggle.classList.toggle('ub-row-action--danger', active);
                return node;
            }));
            if (!admins.length) message(body, 5, 'No platform admin.');
        } catch (e) {
            if (e?.isSessionExpired) return;
            body.replaceChildren();
            error.hidden = false;
        }
    }

    body.addEventListener('click', (event) => {
        const button = event.target.closest('[data-admin-toggle]');
        if (!button) return;
        const admin = admins.find((a) => String(a.id) === button.dataset.adminId);
        if (!admin) return;
        const active = admin.status === 'active';
        if (toggleTitle) toggleTitle.textContent = `${active ? 'Disable' : 'Enable'} admin`;
        toggleText.textContent = active
            ? `${admin.full_name} can no longer sign in to the platform console. Nothing is deleted; you can enable them again.`
            : `${admin.full_name} can sign in to the platform console again.`;
        toggleSubmit.querySelector('span').textContent = active ? 'Disable' : 'Enable';
        toggleSubmit.classList.toggle('ub-btn--danger', active);
        toggleSubmit.classList.toggle('ub-btn--primary', !active);
        toggleForm.dataset.ubApi = `POST platform/admins/${admin.id}/${active ? 'disable' : 'enable'}`;
    });
    toggleForm.addEventListener('ub:api-success', (event) => {
        toggleDialog.close();
        const a = event.detail.data;
        toast(`${a.full_name} ${a.status === 'active' ? 'enabled' : 'disabled'}.`, { variant: 'success' });
        load();
    });
    document.querySelector('[data-admin-form]')?.addEventListener('ub:api-success', (event) => {
        document.getElementById('admin-dialog').close();
        toast(`${event.detail.data.full_name} can now sign in to the platform console.`, { variant: 'success' });
        load();
    });
    root.querySelector('[data-admins-retry]')?.addEventListener('click', load);
    load();
}

// ============================================================== platform audit log
const auditRoot = document.querySelector('[data-platform-audit]');
if (auditRoot) {
    createListPage({
        root: auditRoot, endpoint: 'platform/audit-logs', noun: ['event', 'events'], perPage: 50,
        query: () => ({ scope: 'all' }), // D-108 step B: with the admins' actions on organizations
        render: (a) => {
            const node = fromTemplate('audit-row');
            fill(node, { when: a.created_at ? dateTimeText(a.created_at) : '–', action: a.action.replaceAll('_', ' '), details: a.details || '–', ip: a.ip_address || '–' });
            const org = node.querySelector('[data-field="organization"]');
            if (a.organization_id) {
                const link = document.createElement('a');
                link.className = 'ub-link';
                link.href = `/platform/organizations/${a.organization_id}`;
                link.textContent = a.organization_name || `#${a.organization_id}`;
                org.replaceChildren(link);
            } else {
                org.textContent = 'Platform';
                org.classList.add('ub-muted');
            }
            return node;
        },
    }).load();
}

// ============================================================== D-108 step B: overview
const SUB_LABEL = { trial: ['info', 'Trial'], active: ['success', 'Active'], past_due: ['warning', 'Past due'], cancelled: ['neutral', 'Cancelled'], none: ['neutral', 'No plan'] };
const ORG_LABEL = { active: ['success', 'Active'], suspended: ['danger', 'Suspended'] };
const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

function rowsOf(tbody, rows) {
    tbody.replaceChildren(...rows.map(([cell, value]) => {
        const tr = document.createElement('tr');
        const a = document.createElement('td');
        a.append(cell);
        const b = document.createElement('td');
        b.className = 'ub-num';
        b.textContent = number(value);
        tr.append(a, b);
        return tr;
    }));
}

const overviewRoot = document.querySelector('[data-platform-overview]');
if (overviewRoot) initOverview(overviewRoot);

function initOverview(root) {
    const form = root.querySelector('[data-overview-period]');
    const body = root.querySelector('[data-overview-body]');
    const error = root.querySelector('[data-overview-error]');
    const stat = (key, value, note = '') => {
        root.querySelector(`[data-overview-stat="${key}"]`).textContent = value;
        root.querySelector(`[data-overview-note="${key}"]`).textContent = note;
    };
    let request = 0;

    async function load() {
        const mine = ++request;
        error.hidden = true;
        body.setAttribute('aria-busy', 'true');
        try {
            const params = new URLSearchParams({ from: form.elements.from.value, to: form.elements.to.value });
            const r = await api(`platform/overview?${params}`);
            if (mine !== request) return;
            const d = r.data;
            stat('active', number(d.organizations.active), `${number(d.organizations.total)} in total · ${number(d.organizations.suspended)} suspended`);
            stat('new', number(d.organizations.new_in_period), `${dateText(r.period.from)} – ${dateText(r.period.to)}`);
            stat('members', number(d.members.active), `${number(d.near_limit)} ${d.near_limit === 1 ? 'organization' : 'organizations'} near the plan limit`);
            stat('trials', number(d.subscriptions.trials_ending_soon), `within ${r.rules.soon_days} days · ${number(d.subscriptions.periods_ending_soon)} paid ${d.subscriptions.periods_ending_soon === 1 ? 'period' : 'periods'} too`);
            stat('past_due', number(d.subscriptions.past_due), 'Reports → Subscriptions due');
            stat('inactive', number(d.inactive), 'active organizations');
            renderBarChart(root.querySelector('[data-overview-signups]'),
                d.signups.map((m) => ({ label: MONTHS[Number(m.month.slice(5)) - 1], name: m.month, value: m.organizations })),
                { caption: 'New organizations per month', valueText: (v) => `${number(v)} ${Number(v) === 1 ? 'organization' : 'organizations'}` });
            rowsOf(root.querySelector('[data-overview-subs]'), ['trial', 'active', 'past_due', 'cancelled', 'none'].map((k) => [badge(...SUB_LABEL[k]), d.subscriptions[k]]));
            rowsOf(root.querySelector('[data-overview-plans]'), d.plans.length
                ? d.plans.map((p) => [document.createTextNode(`${p.name}${p.status === 'retired' ? ' (retired)' : ''}`), p.organizations])
                : [[document.createTextNode('No plan yet'), 0]]);
            root.querySelector('[data-overview-limit]').textContent = `${number(d.near_limit)} ${d.near_limit === 1 ? 'organization uses' : 'organizations use'} ${Math.round(r.rules.near_limit * 100)} % or more of their plan's users.`;
            body.removeAttribute('aria-busy');
        } catch (e) {
            if (e?.isSessionExpired || mine !== request) return;
            if (e?.errors) toast(Object.values(e.errors)[0][0], { variant: 'danger' });
            else error.hidden = false;
        }
    }
    form.addEventListener('change', load);
    form.addEventListener('click', (event) => { if (event.target.closest('[data-from]')) setTimeout(load); });
    form.addEventListener('submit', (event) => event.preventDefault());
    root.querySelector('[data-overview-retry]')?.addEventListener('click', load);
    load();
}

// ============================================================== D-108 step B: reports
const reportsRoot = document.querySelector('[data-platform-reports]');
if (reportsRoot) initReports(reportsRoot);

function initReports(root) {
    const form = root.querySelector('[data-report-form]');
    const tbody = root.querySelector('[data-report-body]');
    const empty = root.querySelector('[data-report-empty]');
    const error = root.querySelector('[data-report-error]');
    const count = root.querySelector('[data-report-count]');
    const csv = root.querySelector('[data-report-csv]');
    const period = root.querySelector('[data-report-period]');
    const url = new URLSearchParams(window.location.search);
    if (['all', 'due', 'signups'].includes(url.get('view'))) form.elements.view.value = url.get('view');
    let request = 0;
    let timer;

    const params = () => {
        const p = new URLSearchParams({ view: form.elements.view.value });
        if (form.elements.q.value.trim()) p.set('q', form.elements.q.value.trim());
        if (form.elements.view.value === 'signups') { p.set('from', form.elements.from.value); p.set('to', form.elements.to.value); }
        return p;
    };

    async function load() {
        const mine = ++request;
        period.hidden = form.elements.view.value !== 'signups';
        const p = params();
        csv.href = `/api/v1/platform/reports/organizations?${p}&format=csv`;
        window.history.replaceState(null, '', `?view=${form.elements.view.value}`);
        error.hidden = true;
        try {
            const r = await api(`platform/reports/organizations?${p}`);
            if (mine !== request) return;
            tbody.replaceChildren(...r.data.map((o) => {
                const node = fromTemplate('report-row');
                const ends = o.subscription_status === 'trial' ? o.trial_ends_at : o.current_period_ends_at;
                fill(node, {
                    name: o.name, slug: o.slug, plan: o.plan || '–',
                    ends: ends ? dateText(ends) : '–',
                    users: o.max_users ? `${number(o.members)} / ${number(o.max_users)}` : number(o.members),
                    last: o.last_sign_in ? dateTimeText(o.last_sign_in) : 'Never',
                    created: dateText(o.created_at),
                });
                node.querySelector('[data-field="name"]').href = `/platform/organizations/${o.id}`;
                node.querySelector('[data-slot="status"]').append(badge(...(ORG_LABEL[o.status] || ['neutral', o.status])));
                node.querySelector('[data-slot="subscription"]').append(badge(...SUB_LABEL[o.subscription_status || 'none']));
                if (o.max_users && o.members >= o.max_users) node.querySelector('[data-field="users"]').classList.add('ub-text-warning');
                return node;
            }));
            empty.hidden = r.data.length > 0;
            count.textContent = `${number(r.meta.total)} ${r.meta.total === 1 ? 'organization' : 'organizations'}`;
        } catch (e) {
            if (e?.isSessionExpired || mine !== request) return;
            tbody.replaceChildren();
            if (e?.errors) toast(Object.values(e.errors)[0][0], { variant: 'danger' });
            else error.hidden = false;
        }
    }
    form.addEventListener('change', load);
    form.addEventListener('input', (event) => { if (event.target.name === 'q') { clearTimeout(timer); timer = setTimeout(load, 350); } });
    form.addEventListener('click', (event) => { if (event.target.closest('[data-from]')) setTimeout(load); });
    form.addEventListener('submit', (event) => event.preventDefault());
    root.querySelector('[data-report-retry]')?.addEventListener('click', load);
    load();
}
