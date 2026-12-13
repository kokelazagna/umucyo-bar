// F6b platform console (2026-12-10): the organizations on Umucyo Bar, for SUPER_ADMIN only, over the
// accepted B11 API (/api/v1/platform/*). The server authorizes the platform guard again on every read
// and write; these pages only show what it answered.
import { api } from '../api';
import { toast } from '../ui/toast';
import { number, dateText } from '../lib/format';
import { fromTemplate, fill } from '../lib/dom';
import { createListPage } from '../lib/list-page';

const ORG_STATUS = { active: ['success', 'Active'], suspended: ['danger', 'Suspended'] };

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

    document.querySelector('[data-org-retry]')?.addEventListener('click', load);
    load();
}
