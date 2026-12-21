// F6b platform console (2026-12-10): the organizations on ServeGrid, for SUPER_ADMIN only, over the
// accepted B11 API (/api/v1/platform/*). The server authorizes the platform guard again on every read
// and write; these pages only show what it answered.
import { api } from '../api';
import { toast } from '../ui/toast';
import { number, dateText } from '../lib/format';
import { fromTemplate, fill } from '../lib/dom';
import { createListPage } from '../lib/list-page';
import { leave } from '../lib/leave';

const ORG_STATUS = { active: ['success', 'Active'], suspended: ['danger', 'Suspended'] };
const SUB_STATUS = { trial: ['info', 'Trial'], active: ['success', 'Active'], past_due: ['warning', 'Past due'], cancelled: ['neutral', 'Cancelled'] };

function badge([variant, label]) {
    const span = document.createElement('span');
    span.className = `ub-badge ub-badge--${variant}`;
    span.textContent = label;
    return span;
}

function setBadge(el, [variant, label]) {
    el.className = `ub-badge ub-badge--${variant}`;
    el.textContent = label;
}

// ============================================================== organizations list
const listRoot = document.querySelector('[data-platform-organizations]');
if (listRoot) initOrganizations(listRoot);

function initOrganizations(root) {
    const dialog = document.getElementById('organization-toggle');
    const form = dialog.querySelector('[data-organization-toggle-form]');
    const title = dialog.querySelector('.ub-card__title');
    const text = dialog.querySelector('[data-organization-toggle-text]');
    const submit = dialog.querySelector('[data-organization-toggle-submit]');
    const byId = new Map();
    let page;

    root.addEventListener('click', (event) => {
        const button = event.target.closest('[data-row-toggle]');
        if (!button) return;
        const organization = byId.get(String(button.closest('tr')?.dataset.organizationId));
        if (!organization) return;
        const active = organization.status === 'active';
        const verb = active ? 'Suspend' : 'Activate';
        title.textContent = `${verb} organization`;
        text.textContent = active
            ? `${organization.name} can no longer sign in and its members are signed out on their next request. Its records stay untouched.`
            : `${organization.name} can sign in again, with its existing members and records.`;
        submit.querySelector('span').textContent = verb;
        submit.classList.toggle('ub-btn--danger', active); // suspending takes access away: red, as other destructive confirmations
        submit.classList.toggle('ub-btn--primary', !active);
        form.dataset.ubApi = `POST platform/organizations/${organization.id}/${active ? 'suspend' : 'activate'}`;
    });
    form.addEventListener('ub:api-success', (event) => {
        dialog.close();
        toast(`${event.detail.data.name} ${event.detail.data.status === 'active' ? 'activated' : 'suspended'}.`, { variant: 'success' });
        page?.load();
    });

    // D-108 step A: New organization. The short name follows the business name until it is edited by hand.
    const newDialog = document.getElementById('organization-new');
    const newForm = newDialog?.querySelector('[data-organization-new-form]');
    if (newForm) {
        const name = newForm.querySelector('[data-org-new-name]');
        const slug = newForm.querySelector('[data-org-new-slug]');
        let slugEdited = false;
        const slugify = (text) => text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
            .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 100);
        name.addEventListener('input', () => { if (!slugEdited) slug.value = slugify(name.value); });
        slug.addEventListener('input', () => { slugEdited = slug.value !== ''; });
        newForm.addEventListener('ub:api-success', (event) => {
            const created = event.detail.data;
            toast(`${created.name} created. Its owner can sign in now.`, { variant: 'success' });
            leave(`/platform/organizations/${created.id}`, event.target.querySelector('button[type="submit"]'));
        });
    }

    page = createListPage({
        root, endpoint: 'platform/organizations', noun: ['organization', 'organizations'],
        local: {
            search: (o) => [o.name, o.slug].join(' '),
            match: (o, filters) => (!filters.status || o.status === filters.status),
        },
        render: (o) => {
            const node = fromTemplate('organization-row');
            const active = o.status === 'active';
            fill(node, {
                name: o.name,
                slug: o.slug,
                members: number(o.members),
                created: o.created_at ? dateText(o.created_at) : '–',
            });
            node.dataset.organizationId = String(o.id);
            node.querySelector('[data-field="name"]').href = `/platform/organizations/${o.id}`;
            node.querySelector('[data-slot="status"]').append(badge(ORG_STATUS[o.status] || ['neutral', o.status]));
            const view = node.querySelector('[data-row-view]');
            view.href = `/platform/organizations/${o.id}`;
            view.setAttribute('aria-label', `View ${o.name}`);
            const toggle = node.querySelector('[data-row-toggle]');
            toggle.setAttribute('data-ub-open', 'organization-toggle');
            toggle.title = active ? 'Suspend' : 'Activate';
            toggle.querySelector('use')?.setAttribute('href', `#i-${active ? 'ban' : 'circle-check'}`);
            toggle.classList.toggle('ub-row-action--danger', active);
            toggle.setAttribute('aria-label', `${active ? 'Suspend' : 'Activate'} ${o.name}`);
            byId.set(String(o.id), o);
            return node;
        },
        onError: () => byId.clear(),
    });
    page.load();
}

// ============================================================== organization page
const showRoot = document.querySelector('[data-platform-organization]');
if (showRoot) initOrganization(showRoot);

function initOrganization(root) {
    const id = Number(root.dataset.platformOrganization) || 0;
    const body = root.querySelector('[data-org-body]');
    const error = root.querySelector('[data-org-error]');
    const owners = root.querySelector('[data-org-owners]');
    const headerBadge = document.querySelector('[data-organization-status]');
    const facts = (name) => document.querySelector(`[data-org="${name}"]`);
    const dialog = document.getElementById('organization-toggle');
    const form = dialog.querySelector('[data-organization-toggle-form]');
    const title = dialog.querySelector('.ub-card__title');
    const text = dialog.querySelector('[data-organization-toggle-text]');
    const submit = dialog.querySelector('[data-organization-toggle-submit]');
    const open = document.querySelector('[data-organization-toggle-open]');
    let organization = null;

    function render(data) {
        organization = data;
        const active = data.status === 'active';
        setBadge(headerBadge, ORG_STATUS[data.status] || ['neutral', data.status]);
        setBadge(facts('status'), ORG_STATUS[data.status] || ['neutral', data.status]);
        facts('slug').textContent = data.slug || '–';
        facts('created').textContent = data.created_at ? dateText(data.created_at) : '–';
        facts('members').textContent = number(data.members);
        owners.replaceChildren(...(data.owners || []).map((owner) => {
            const node = fromTemplate('organization-owner-row');
            fill(node, { name: owner.full_name, username: `@${owner.username}` });
            node.querySelector('[data-slot="status"]').append(badge(owner.status === 'active' ? ORG_STATUS.active : ['neutral', 'Inactive']));
            return node;
        }));
        if ((data.owners || []).length === 0) {
            const tr = document.createElement('tr');
            const td = document.createElement('td');
            td.colSpan = 3;
            td.className = 'ub-muted';
            td.textContent = 'No owner is recorded for this organization.';
            tr.append(td);
            owners.replaceChildren(tr);
        }
        open.querySelector('span').textContent = active ? 'Suspend' : 'Activate';
        open.querySelector('use')?.setAttribute('href', `#i-${active ? 'ban' : 'circle-check'}`);
        open.classList.toggle('ub-btn--danger-outline', active);
        body.removeAttribute('aria-busy');
        body.hidden = false;
    }

    function load() {
        error.hidden = true;
        body.hidden = false;
        body.setAttribute('aria-busy', 'true');
        return api(`platform/organizations/${id}`).then((response) => render(response.data)).catch((e) => {
            if (e?.isSessionExpired) return;
            body.hidden = true;
            error.hidden = false;
        });
    }

    open.addEventListener('click', () => {
        if (!organization) return;
        const active = organization.status === 'active';
        const verb = active ? 'Suspend' : 'Activate';
        title.textContent = `${verb} organization`;
        text.textContent = active
            ? `${organization.name} can no longer sign in and its members are signed out on their next request. Its records stay untouched.`
            : `${organization.name} can sign in again, with its existing members and records.`;
        submit.querySelector('span').textContent = verb;
        submit.classList.toggle('ub-btn--danger', active); // suspending takes access away: red, as other destructive confirmations
        submit.classList.toggle('ub-btn--primary', !active);
        form.dataset.ubApi = `POST platform/organizations/${id}/${active ? 'suspend' : 'activate'}`;
    });
    form.addEventListener('ub:api-success', (event) => {
        dialog.close();
        render(event.detail.data);
        toast(`${event.detail.data.name} ${event.detail.data.status === 'active' ? 'activated' : 'suspended'}.`, { variant: 'success' });
    });

    document.querySelector('[data-org-retry]')?.addEventListener('click', () => { load(); loadSubscription(); });
    load();

    // ---- D-108 step A: subscription (informational; only Suspend blocks access) ----
    const subForm = document.querySelector('[data-sub-form]');
    const sub = (name) => document.querySelector(`[data-sub="${name}"]`);
    let current = null;

    function renderSubscription(data) {
        current = data;
        document.querySelector('[data-sub-none]').hidden = !!data;
        document.querySelector('[data-sub-facts]').hidden = !data;
        document.querySelector('[data-sub-edit] span').textContent = data ? 'Change' : 'Set a plan';
        if (!data) return;
        sub('plan').textContent = `${data.plan.name}${data.plan.status === 'retired' ? ' (retired)' : ''}`;
        setBadge(sub('status'), SUB_STATUS[data.status] || ['neutral', data.status]);
        const limit = data.plan.max_users;
        sub('users').textContent = limit ? `${number(data.usage.active_users)} of ${number(limit)}` : `${number(data.usage.active_users)} (no limit)`;
        sub('users').classList.toggle('ub-text-warning', !!limit && data.usage.active_users >= limit);
        sub('trial').textContent = data.trial_ends_at ? dateText(data.trial_ends_at) : '–';
        sub('period').textContent = data.current_period_ends_at ? dateText(data.current_period_ends_at) : '–';
        sub('notes').textContent = data.notes || '–';
    }

    function loadSubscription() {
        return api(`platform/organizations/${id}/subscription`).then((r) => renderSubscription(r.data)).catch((e) => {
            if (!e?.isSessionExpired) toast('The subscription could not be loaded.', { variant: 'danger' });
        });
    }

    document.querySelector('[data-sub-edit]')?.addEventListener('click', async () => {
        const select = subForm.querySelector('[data-sub-plans]');
        select.replaceChildren(new Option('Loading plans…', ''));
        try {
            const plans = (await api('platform/plans')).data.filter((p) => p.status === 'active');
            select.replaceChildren(new Option(plans.length ? 'Choose a plan' : 'No active plan: add one on the Plans page', ''),
                ...plans.map((p) => new Option(`${p.name}${p.max_users ? ` · up to ${p.max_users} users` : ''}`, String(p.id))));
        } catch (e) {
            select.replaceChildren(new Option('Plans could not be loaded', ''));
        }
        select.value = current ? String(current.plan.id) : '';
        subForm.elements.status.value = current?.status || 'trial';
        subForm.elements.trial_ends_at.value = current?.trial_ends_at || '';
        subForm.elements.current_period_ends_at.value = current?.current_period_ends_at || '';
        subForm.elements.notes.value = current?.notes || '';
    });
    subForm?.addEventListener('ub:api-success', (event) => {
        document.getElementById('organization-subscription').close();
        renderSubscription(event.detail.data);
        toast('Subscription saved.', { variant: 'success' });
    });
    loadSubscription();
}
