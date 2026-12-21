// F6 administration (2026-12-10): users, the audit viewer, the organization and its data export,
// over the accepted B11 API. The server authorizes every read and write again; the pages show what
// it answered and never compute a financial or access figure themselves.
import { api } from '../api';
import { toast } from '../ui/toast';
import { number, dateText, dateTimeText } from '../lib/format';
import { fromTemplate, fill } from '../lib/dom';
import { createListPage, rowActions } from '../lib/list-page';
import { downloadFile } from '../lib/download';
import { hold, leave, release } from '../lib/leave';

const ROLE_LABEL = { owner: 'Owner', manager: 'Manager', cashier: 'Cashier', stock_manager: 'Stock Manager', waiter: 'Waiter' };
const STATUS = { active: ['success', 'Active'], inactive: ['neutral', 'Inactive'] };
const ORG_STATUS = { active: ['success', 'Active'], suspended: ['danger', 'Suspended'] };
const PLAN_STATUS = { trial: ['info', 'Trial'], active: ['success', 'Active'], past_due: ['warning', 'Past due'], cancelled: ['danger', 'Cancelled'] };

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

/** Add the options of an API list (id/name) to a select, keeping its first "all" option. */
function fillSelect(select, rows, label = (row) => row.name, value = (row) => row.id) {
    const first = select.options[0] ?? null;
    const current = select.value;
    select.replaceChildren(...(first ? [first] : []), ...rows.map((row) => {
        const option = document.createElement('option');
        option.value = String(value(row));
        option.textContent = label(row);
        return option;
    }));
    select.value = current;
}

// ================================================================== users list
const usersRoot = document.querySelector('[data-ub-admin="users"]');
if (usersRoot) initUsers(usersRoot);

function initUsers(root) {
    const me = String(root.dataset.currentUser || '');
    const roleSelect = root.querySelector('[data-users-roles]');
    const body = root.querySelector('[data-list-body]');
    const dialog = document.getElementById('user-toggle');
    const toggleForm = dialog.querySelector('[data-user-toggle-form]');
    const toggleTitle = dialog.querySelector('.ub-card__title');
    const toggleText = dialog.querySelector('[data-user-toggle-text]');
    const toggleSubmit = dialog.querySelector('[data-user-toggle-submit]');
    const byId = new Map();
    let page;

    body.addEventListener('click', (event) => {
        const button = event.target.closest('[data-row-toggle]');
        if (!button) return;
        const user = byId.get(String(button.closest('tr')?.dataset.userId));
        if (!user) return;
        const active = user.status === 'active';
        const verb = active ? 'Deactivate' : 'Activate';
        toggleTitle.textContent = `${verb} user`;
        toggleText.textContent = active
            ? `${user.full_name} can no longer sign in. Their history and audit entries stay unchanged.`
            : `${user.full_name} can sign in to this organization again.`;
        toggleSubmit.querySelector('span').textContent = verb;
        toggleSubmit.classList.toggle('ub-btn--danger', active); // deactivating: red, as other destructive confirmations
        toggleSubmit.classList.toggle('ub-btn--primary', !active);
        toggleForm.dataset.ubApi = `POST users/${user.id}/toggle`;
    });
    toggleForm.addEventListener('ub:api-success', (event) => {
        dialog.close();
        toast(`${event.detail.data.full_name} ${event.detail.data.status === 'active' ? 'activated' : 'deactivated'}.`, { variant: 'success' });
        page?.load();
    });

    const start = (roles) => {
        // The filter matches the row's role name (the list API sends `role`, not an id).
        fillSelect(roleSelect, roles, (role) => ROLE_LABEL[role.name] || role.name, (role) => role.name);
        page = createListPage({
            root, endpoint: 'users', noun: ['user', 'users'],
            local: {
                search: (u) => [u.full_name, u.username, u.email, u.phone, u.role].join(' '),
                match: (u, f) => (!f.role || u.role === f.role) && (!f.status || u.status === f.status),
            },
            render: (u) => {
                const node = fromTemplate('user-row');
                const self = String(u.id) === me;
                const active = u.status === 'active';
                fill(node, {
                    name: u.full_name,
                    username: `@${u.username}${self ? ' · you' : ''}`,
                    role: ROLE_LABEL[u.role] || u.role,
                    email: u.email || '–',
                    phone: u.phone || '',
                    last: u.last_login_at ? dateTimeText(u.last_login_at) : 'Never',
                });
                node.dataset.userId = String(u.id);
                node.querySelector('[data-field="name"]').href = `/admin/users/${u.id}`;
                node.querySelector('[data-slot="status"]').append(badge(STATUS[u.status] || ['neutral', u.status]));
                rowActions(node, { name: u.full_name, edit: `/admin/users/${u.id}` }); // no View: the user page is the edit page
                const toggle = node.querySelector('[data-row-toggle]');
                if (self) {
                    toggle?.remove(); // you cannot change your own status
                } else if (toggle) {
                    toggle.setAttribute('data-ub-open', 'user-toggle');
                    toggle.title = active ? 'Deactivate' : 'Activate';
                    toggle.querySelector('use')?.setAttribute('href', `#i-${active ? 'ban' : 'circle-check'}`);
                    toggle.classList.toggle('ub-row-action--danger', active);
                    toggle.setAttribute('aria-label', `${active ? 'Deactivate' : 'Activate'} ${u.full_name}`);
                }
                byId.set(String(u.id), u);
                return node;
            },
            onError: () => byId.clear(),
        });
        page.load();
    };

    api('roles').then((response) => start(response.data || [])).catch(() => start([]));
}

// ================================================================== user page
const userRoot = document.querySelector('[data-ub-admin="user"]');
if (userRoot) initUser(userRoot);

function initUser(root) {
    const id = Number(root.dataset.userId) || 0;
    const self = root.dataset.self === '1';
    const home = root.dataset.home === '1';
    const form = root.querySelector('[data-user-form]');
    const roleSelect = root.querySelector('[data-user-roles]');
    const statusBadge = root.querySelector('[data-user-status]');
    const error = root.querySelector('[data-user-error]');
    const save = root.querySelector('[data-user-save]');
    const passwordCard = root.querySelector('[data-user-password]')?.closest('.ub-card');

    if (self) { // the server refuses it too; hiding the fields keeps the page honest
        roleSelect.disabled = true;
        form.elements.status.disabled = true;
    }
    if (!home) { // name, username, e-mail and password belong to the account's own organization
        ['full_name', 'username', 'email', 'phone'].forEach((name) => { form.elements[name].readOnly = true; });
        if (passwordCard) passwordCard.hidden = true;
    }

    function render(member) {
        form.elements.full_name.value = member.full_name || '';
        form.elements.username.value = member.username || '';
        form.elements.email.value = member.email || '';
        form.elements.phone.value = member.phone || '';
        form.elements.role_id.value = String(member.role_id);
        form.elements.status.value = member.status;
        if (statusBadge) setBadge(statusBadge, STATUS[member.status] || ['neutral', member.status]);
        error.hidden = true;
        form.removeAttribute('aria-busy');
        save.disabled = false;
    }

    function load() {
        return api(`users/${id}`).then((response) => render(response.data)).catch((e) => {
            if (e?.isSessionExpired) return;
            form.setAttribute('aria-busy', 'false');
            error.hidden = false;
        });
    }

    root.querySelector('[data-user-retry]')?.addEventListener('click', load);
    form.addEventListener('ub:api-success', (event) => {
        if (id) return; // editing stays on the page; the toast confirms
        leave(`/admin/users/${event.detail.data.id}`, event.target.querySelector('button[type="submit"]'));
    });

    if (id) save.disabled = true;
    api('roles').then((response) => {
        fillSelect(roleSelect, response.data || [], (role) => ROLE_LABEL[role.name] || role.name);
        if (id) load();
    }).catch(() => {
        toast('The roles could not be loaded. Reload the page, then try again.', { variant: 'danger' });
        if (id) load();
    });
}

// ================================================================== audit log
const auditRoot = document.querySelector('[data-ub-admin="audit"]');
if (auditRoot) initAudit(auditRoot);

function initAudit(root) {
    const actionSelect = root.querySelector('[data-audit-actions]');
    const userSelect = root.querySelector('[data-audit-users]');

    const start = () => {
        const page = createListPage({
            root, endpoint: 'audit-logs', noun: ['entry', 'entries'], perPage: 50,
            render: (a) => {
                const node = fromTemplate('audit-row');
                fill(node, {
                    time: dateTimeText(a.created_at),
                    user: a.full_name || a.username || 'System',
                    username: a.full_name && a.username ? `@${a.username}` : '',
                    record: a.entity_type ? `${a.entity_type}${a.entity_id ? ` #${a.entity_id}` : ''}` : '–',
                    details: a.details || '–',
                    ip: a.ip_address || '–',
                });
                const action = document.createElement('code');
                action.textContent = a.action;
                node.querySelector('[data-slot="action"]').append(action);
                return node;
            },
        });
        page.load();
    };

    Promise.allSettled([api('audit-logs/actions'), api('users', { query: { per_page: 100 } })]).then(([actions, users]) => {
        if (actions.status === 'fulfilled') fillSelect(actionSelect, (actions.value.data || []).map((action) => ({ action })), (row) => row.action, (row) => row.action);
        if (users.status === 'fulfilled') fillSelect(userSelect, users.value.data || [], (u) => u.full_name || u.username);
        start();
    });
}

// ================================================================== organization
const orgRoot = document.querySelector('[data-ub-admin="organization"]');
if (orgRoot) initOrganization(orgRoot);

function initOrganization(root) {
    const body = root.querySelector('[data-org-body]');
    const form = root.querySelector('[data-org-form]');
    const error = root.querySelector('[data-org-error]');
    const plan = root.querySelector('[data-org-plan]');
    const planEmpty = root.querySelector('[data-org-plan-empty]');
    const fact = (name) => root.querySelector(`[data-org="${name}"]`);

    function renderOrganization(org) {
        ['name', 'legal_name', 'tin', 'phone', 'email', 'website', 'address', 'receipt_note'].forEach((field) => { form.elements[field].value = org[field] || ''; });
        renderLogo(org.logo);
        fact('slug').textContent = org.slug || '–';
        setBadge(fact('status'), ORG_STATUS[org.status] || ['neutral', org.status]);
        fact('created').textContent = org.created_at ? dateText(org.created_at) : '–';
        fact('members').textContent = number(org.members);
        body.removeAttribute('aria-busy');
    }

    // The logo (D-143): sent as text, checked and drawn again by the server.
    const logo = (name) => root.querySelector(`[data-org-logo-${name}]`);
    function renderLogo(uri) {
        logo('empty').hidden = !!uri;
        logo('frame').hidden = !uri;
        logo('remove').hidden = !uri;
        if (uri) logo('image').src = uri;
    }
    function logoError(message) {
        logo('error').textContent = message;
        logo('error').hidden = !message;
        if (message) { logo('file').setAttribute('aria-invalid', 'true'); logo('file').setAttribute('aria-describedby', 'org-logo-error'); }
        else { logo('file').removeAttribute('aria-invalid'); logo('file').removeAttribute('aria-describedby'); }
    }
    async function saveLogo(options, message) {
        logo('file').disabled = true;
        hold(logo('remove'));
        try {
            const { data } = await api('organization/logo', options);
            renderLogo(data.logo);
            toast(message);
        } catch (e) {
            if (!e?.isSessionExpired) logoError(e?.errors?.logo?.[0] || e?.message || 'The logo could not be saved.');
        } finally {
            logo('file').disabled = false;
            release(logo('remove'));
            logo('file').value = '';
        }
    }
    logo('file').addEventListener('change', () => {
        const file = logo('file').files[0];
        logoError('');
        if (!file) return;
        if (file.size > 2 * 1024 * 1024) { logoError('Choose a PNG, JPG or WebP picture of at most 2 MB.'); logo('file').value = ''; return; }
        const reader = new FileReader();
        reader.onload = () => saveLogo({ method: 'PUT', body: { logo: reader.result } }, 'Logo saved.');
        reader.onerror = () => logoError('The picture could not be read. Choose it again.');
        reader.readAsDataURL(file);
    });
    logo('remove').addEventListener('click', () => { logoError(''); saveLogo({ method: 'DELETE' }, 'Logo removed.'); });

    function renderPlan(sub) {
        plan.replaceChildren();
        planEmpty.hidden = sub !== null;
        plan.hidden = sub === null;
        if (sub === null) return;
        const list = document.createElement('dl');
        list.className = 'ub-kv';
        const add = (term, value, node = null) => {
            const dt = document.createElement('dt');
            dt.textContent = term;
            const dd = document.createElement('dd');
            if (node) dd.append(node);
            else dd.textContent = value;
            list.append(dt, dd);
        };
        add('Plan', `${sub.plan.name} (${sub.plan.code})`);
        add('Status', null, badge(PLAN_STATUS[sub.status] || ['neutral', sub.status]));
        add('User limit', sub.plan.max_users === null ? 'Unlimited' : `Up to ${number(sub.plan.max_users)}`);
        add('Locations', sub.plan.max_locations === null ? 'Unlimited' : `Up to ${number(sub.plan.max_locations)}`);
        add('Active users', number(sub.usage.active_users));
        if (sub.trial_ends_at) add('Trial ends', dateText(sub.trial_ends_at));
        if (sub.current_period_ends_at) add('Period ends', dateText(sub.current_period_ends_at));
        plan.append(list);
    }

    function load() {
        error.hidden = true;
        body.setAttribute('aria-busy', 'true');
        return Promise.all([api('organization'), api('organization/subscription')]).then(([org, sub]) => {
            renderOrganization(org.data);
            renderPlan(sub.data ?? null);
        }).catch((e) => {
            if (e?.isSessionExpired) return;
            body.setAttribute('aria-busy', 'false');
            plan.hidden = true;
            error.hidden = false;
        });
    }

    root.querySelector('[data-org-retry]')?.addEventListener('click', load);
    load();
}

// ================================================================== data export
// The ZIP is fetched with the session: a refusal or a server error is a message, not a JSON page.
document.querySelectorAll('[data-export-download]').forEach((button) => {
    button.addEventListener('click', () => downloadFile(button.dataset.exportDownload, button, 'organization-export.zip'));
});
