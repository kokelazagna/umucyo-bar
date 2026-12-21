// D-105 Floor setup: areas, tables and waiter assignments over GET areas, GET tables, GET/POST/DELETE
// waiter-assignments, POST/PUT areas and tables. The server checks every change; after each one the
// page reloads what the server holds.
import { api } from '../api';
import { toast } from '../ui/toast';
import { number } from '../lib/format';
import { fromTemplate, fill, uid, fieldError, clearFieldErrors } from '../lib/dom';
import { formAlert } from '../lib/action-form';
import { hold, release } from '../lib/leave';

const STATUS = {
    available: ['success', 'Free'],
    occupied: ['info', 'Open tab'],
    reserved: ['warning', 'Reserved'],
    out_of_service: ['neutral', 'Out of service'],
};

const root = document.querySelector('[data-ub-floor-setup]');
if (root) init(root);

function badge([variant, text]) {
    const span = document.createElement('span');
    span.className = `ub-badge ub-badge--${variant}`;
    span.textContent = text;
    return span;
}

function init(root) {
    const q = (s) => root.querySelector(s);
    const list = q('[data-setup-areas]');
    const state = { areas: [], tables: [], assignments: [], waiters: [] };

    async function load() {
        q('[data-setup-loading]').hidden = state.areas.length > 0;
        q('[data-setup-error]').hidden = true;
        try {
            const [areas, tables, assignments] = await Promise.all([api('areas'), api('tables'), api('waiter-assignments')]);
            state.areas = areas.data || [];
            state.tables = tables.data || [];
            state.assignments = assignments.data || [];
            state.waiters = assignments.waiters || [];
            render();
        } catch (error) {
            if (!state.areas.length) q('[data-setup-error]').hidden = false;
            else toast(error.message, { variant: 'danger' });
        } finally {
            q('[data-setup-loading]').hidden = true;
        }
    }

    function chips(container, rows) {
        container.replaceChildren(...rows.map((row) => {
            const chip = fromTemplate('setup-waiter-chip');
            fill(chip, { name: row.full_name, remove: `Take ${row.full_name} off` });
            chip.querySelector('[data-unassign]').addEventListener('click', () => unassign(row));
            return chip;
        }));
        if (!rows.length) {
            const none = document.createElement('span');
            none.className = 'ub-muted';
            none.textContent = 'None';
            container.append(none);
        }
    }

    function assignForm(form, target, taken, label) {
        const select = form.querySelector('[data-assign-select]');
        const id = uid('assign');
        select.id = id;
        const lab = form.querySelector('[data-assign-label]');
        lab.htmlFor = id;
        lab.textContent = label;
        const free = state.waiters.filter((w) => !taken.includes(w.id));
        select.replaceChildren(new Option(free.length ? 'Add a waiter…' : 'No other waiter', ''), ...free.map((w) => new Option(w.full_name, String(w.id))));
        select.disabled = !free.length;
        form.querySelector('[type="submit"]').disabled = !free.length;
        form.hidden = !state.waiters.length;
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (!select.value) { select.focus(); return; }
            form.querySelector('[type="submit"]').disabled = true;
            try {
                await api('waiter-assignments', { method: 'POST', body: { user_id: Number(select.value), ...target } });
                toast(`${select.selectedOptions[0].text} now serves ${target.area_id ? 'this area' : 'this table'}.`, { variant: 'success' });
                await load();
            } catch (error) {
                toast(Object.values(error.errors || {})[0]?.[0] || error.message, { variant: 'danger' });
                form.querySelector('[type="submit"]').disabled = false;
            }
        });
    }

    async function unassign(row) {
        try {
            await api(`waiter-assignments/${row.id}`, { method: 'DELETE' });
            toast(`${row.full_name} was taken off ${row.area_id ? row.area_name : `table ${row.table_code}`}.`, { variant: 'success' });
            await load();
        } catch (error) {
            toast(error.message, { variant: 'danger' });
        }
    }

    function render() {
        q('[data-setup-no-waiters]').hidden = state.waiters.length > 0;
        q('[data-setup-empty]').hidden = state.areas.length > 0;
        list.replaceChildren(...state.areas.map((area) => {
            const card = fromTemplate('setup-area');
            const tables = state.tables.filter((t) => Number(t.area_id) === Number(area.id));
            const onArea = state.assignments.filter((a) => Number(a.area_id) === Number(area.id));
            fill(card, {
                name: area.name,
                summary: `${number(tables.length)} ${tables.length === 1 ? 'table' : 'tables'} · ${onArea.length ? `${onArea.length} ${onArea.length === 1 ? 'waiter' : 'waiters'}` : 'no waiter: cashier and manager serve it'}`,
                caption: `Tables of ${area.name}`,
            });
            if (!Number(area.active)) card.querySelector('[data-slot="state"]').append(badge(['neutral', 'Inactive']));
            card.querySelector('[data-area-edit]').addEventListener('click', () => openArea(area));
            chips(card.querySelector('[data-slot="waiters"]'), onArea);
            assignForm(card.querySelector('[data-assign-form]'), { area_id: Number(area.id) }, onArea.map((a) => Number(a.user_id)), `Add a waiter to ${area.name}`);

            const body = card.querySelector('[data-slot="tables"]');
            body.replaceChildren(...tables.map((table) => {
                const row = fromTemplate('setup-table-row');
                const onTable = state.assignments.filter((a) => Number(a.table_id) === Number(table.id));
                fill(row, { code: table.code, capacity: number(table.capacity) });
                const status = Number(table.active) ? (STATUS[table.status] || ['neutral', table.status]) : ['neutral', 'Inactive'];
                row.querySelector('[data-slot="status"]').append(badge(status));
                chips(row.querySelector('[data-slot="waiters"]'), onTable);
                assignForm(row.querySelector('[data-assign-form]'), { table_id: Number(table.id) },
                    [...onTable, ...onArea].map((a) => Number(a.user_id)), `Add a waiter to table ${table.code}`);
                row.querySelector('[data-table-edit]').addEventListener('click', () => openTable(table));
                return row;
            }));
            if (!tables.length) {
                const tr = document.createElement('tr');
                const td = document.createElement('td');
                td.colSpan = 5;
                td.className = 'ub-muted';
                td.textContent = 'No tables in this area yet.';
                tr.append(td);
                body.append(tr);
            }
            return card;
        }));
    }

    // ---- Area and table dialogs (B8 endpoints, settings.manage) ----
    const areaDialog = document.getElementById('setup-area-dialog');
    const areaForm = areaDialog.querySelector('[data-area-form]');
    const tableDialog = document.getElementById('setup-table-dialog');
    const tableForm = tableDialog.querySelector('[data-table-form]');
    let editing = null;

    function openArea(area = null) {
        editing = area;
        clearFieldErrors(areaForm);
        formAlert(areaForm, '');
        areaDialog.querySelector('.ub-card__title').textContent = area ? `Edit ${area.name}` : 'New area';
        areaForm.elements.name.value = area?.name ?? '';
        areaForm.elements.sort_order.value = area?.sort_order ?? state.areas.length + 1;
        areaForm.elements.active.checked = area ? Boolean(Number(area.active)) : true;
        areaDialog.showModal();
    }

    function openTable(table = null) {
        if (!state.areas.length) { toast('Add an area first.', { variant: 'info' }); return; }
        editing = table;
        clearFieldErrors(tableForm);
        formAlert(tableForm, '');
        tableDialog.querySelector('.ub-card__title').textContent = table ? `Edit table ${table.code}` : 'New table';
        const select = tableForm.elements.area_id;
        select.replaceChildren(...state.areas.map((a) => new Option(a.name, String(a.id))));
        select.value = String(table?.area_id ?? state.areas[0].id);
        tableForm.elements.code.value = table?.code ?? '';
        tableForm.elements.capacity.value = table?.capacity ?? 4;
        tableForm.elements.floor_position.value = table?.floor_position ?? '';
        tableForm.elements.active.checked = table ? Boolean(Number(table.active)) : true;
        tableDialog.showModal();
    }

    async function save(form, dialog, path, body, done) {
        const submit = form.querySelector('[type="submit"]');
        clearFieldErrors(form);
        formAlert(form, '');
        hold(submit);
        try {
            await api(path, { method: editing ? 'PUT' : 'POST', body });
            dialog.close();
            toast(done, { variant: 'success' });
            await load();
        } catch (error) {
            const errors = error.errors || {};
            Object.entries(errors).forEach(([field, messages]) => {
                const input = form.elements[field];
                if (input) fieldError(input, messages[0]);
            });
            formAlert(form, Object.keys(errors).length ? 'Check the highlighted field.' : error.message);
        } finally {
            release(submit);
        }
    }

    areaForm.addEventListener('submit', (event) => {
        event.preventDefault();
        const f = areaForm.elements;
        save(areaForm, areaDialog, editing ? `areas/${editing.id}` : 'areas',
            { name: f.name.value.trim(), sort_order: Number(f.sort_order.value || 0), active: f.active.checked ? 1 : 0 },
            editing ? 'Area saved.' : 'Area added.');
    });
    tableForm.addEventListener('submit', (event) => {
        event.preventDefault();
        const f = tableForm.elements;
        save(tableForm, tableDialog, editing ? `tables/${editing.id}` : 'tables',
            { code: f.code.value.trim(), capacity: Number(f.capacity.value || 0), area_id: Number(f.area_id.value),
                floor_position: f.floor_position.value.trim(), active: f.active.checked ? 1 : 0 },
            editing ? 'Table saved.' : 'Table added.');
    });

    q('[data-setup-retry]')?.addEventListener('click', load);
    document.querySelector('[data-setup-new-area]').addEventListener('click', () => openArea());
    document.querySelector('[data-setup-new-table]').addEventListener('click', () => openTable());

    load();
}
