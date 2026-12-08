// F4a products, product page and categories (D-078/D-079). Data and every change go through the
// accepted B4 API; the server validates and saves, and the page shows what it answered.
import { api } from '../api';
import { toast } from '../ui/toast';
import { money, number, dateTimeText } from '../lib/format';
import { fromTemplate, fill, uid, fieldError, clearFieldErrors } from '../lib/dom';
import { createListPage, rowActions } from '../lib/list-page';

const STATUS = { active: ['success', 'Active'], inactive: ['neutral', 'Inactive'] };
const UNIT_LABEL = { bottle: 'bottle', can: 'can', crate: 'crate', pack: 'pack' };

function badge(variant, label) {
    const span = document.createElement('span');
    span.className = `ub-badge ub-badge--${variant}`;
    span.textContent = label;
    return span;
}
const statusBadge = (status) => badge(...(STATUS[status] || ['neutral', status]));
const plural = (n, unit) => `${number(n)} ${unit}`;

/** All categories (both statuses) for a select; the API pages at most 100 per request. */
async function allCategories() {
    const rows = [];
    for (let page = 1; page <= 20; page += 1) {
        const response = await api('categories', { query: { page, per_page: 100 } });
        rows.push(...response.data);
        if (response.meta.current_page >= response.meta.last_page) break;
    }
    return rows.sort((a, b) => a.name.localeCompare(b.name));
}

function fillCategorySelect(select, categories, keepFirst = true) {
    const first = keepFirst ? select.options[0] : null;
    const current = select.value;
    select.replaceChildren(...(first ? [first] : []), ...categories.map((c) => {
        const option = document.createElement('option');
        option.value = String(c.id);
        option.textContent = c.status === 'active' ? c.name : `${c.name} (inactive)`;
        return option;
    }));
    select.value = current;
}

// ================================================================== list
/** Quick view of a product from its list row (no extra request); the product page holds the full form and history. */
function showProduct(p) {
    const drawer = document.getElementById('product-view');
    drawer.querySelector('.ub-card__title').textContent = p.name;
    drawer.querySelector('[data-product-view-edit]').href = `/products/${p.id}`;
    const extra = (p.units || []).filter((u) => !u.is_base);
    const rows = [
        ['Brand', p.brand || '–'],
        ['Category', p.category_name || '–'],
        ['Code', p.product_code || '–'],
        ['Barcode', p.barcode || '–'],
        ['In stock', plural(p.quantity_in_stock, p.base_unit)],
        ['Minimum stock', plural(p.min_stock, p.base_unit)],
        ['Selling price', money(p.selling_price)],
        ['Purchase price', money(p.purchase_price)],
        ['Selling units', extra.length ? extra.map((u) => `${u.unit_name} of ${number(u.conversion_factor)} ${p.base_unit}`).join(', ') : 'Base unit only'],
    ];
    const list = drawer.querySelector('[data-product-view-list]');
    list.replaceChildren(...rows.flatMap(([term, value]) => {
        const dt = document.createElement('dt');
        dt.textContent = term;
        const dd = document.createElement('dd');
        dd.textContent = value;
        if (/price|stock/i.test(term)) dd.className = 'ub-num';
        return [dt, dd];
    }));
    const dt = document.createElement('dt');
    dt.textContent = 'Status';
    const dd = document.createElement('dd');
    dd.append(statusBadge(p.status));
    list.append(dt, dd);
}

const list = document.querySelector('[data-ub-products]');
if (list) initList(list);

function initList(root) {
    const categorySelect = root.querySelector('[data-products-categories]');
    const wanted = new URLSearchParams(window.location.search).get('category') || '';
    const page = createListPage({
        root, endpoint: 'products', noun: ['product', 'products'],
        bulk: { label: (p) => p.name, toggle: (p) => `products/${p.id}/toggle` },
        render: (p) => {
            const node = fromTemplate('products-row');
            const extra = (p.units || []).filter((u) => !u.is_base);
            fill(node, {
                name: p.name,
                meta: p.brand || '',
                code: p.product_code || '–',
                barcode: p.barcode || '–',
                'barcode-sub': p.barcode ? `Barcode ${p.barcode}` : '',
                codes: [p.product_code, p.barcode].filter(Boolean).join(' · '),
                category: p.category_name || '',
                stock: plural(p.quantity_in_stock, p.base_unit),
                selling: money(p.selling_price),
                purchase: money(p.purchase_price),
                units: extra.length ? extra.map((u) => `${u.unit_name} of ${number(u.conversion_factor)}`).join(', ') : '–',
            });
            node.querySelector('a').href = `/products/${p.id}`;
            const qty = Number(p.quantity_in_stock);
            if (qty <= 0) node.querySelector('[data-slot="stock-state"]').append(badge('danger', 'Out of stock'));
            else if (qty <= Number(p.min_stock)) node.querySelector('[data-slot="stock-state"]').append(badge('warning', 'Low'));
            node.querySelector('[data-slot="status"]').append(statusBadge(p.status));
            rowActions(node, { name: p.name, edit: `/products/${p.id}` });
            const view = node.querySelector('[data-row-view]');
            view.setAttribute('data-ub-open', 'product-view');
            view.addEventListener('click', () => showProduct(p));
            return node;
        },
    });
    // The first load waits for the category options, so a category filter from the URL is kept.
    allCategories().then((rows) => { fillCategorySelect(categorySelect, rows); categorySelect.value = wanted; })
        .catch(() => {}).finally(() => page.load());
}

// ================================================================== product page
const productRoot = document.querySelector('[data-ub-product]');
if (productRoot) initProduct(productRoot);

function initProduct(root) {
    const id = Number(root.dataset.ubProduct) || 0;
    const canConvert = root.dataset.canConvert === '1';
    const q = (selector) => document.querySelector(selector);
    const form = q('[data-product-form]');
    const el = {
        alert: form.querySelector('[data-ub-form-error]'), alertText: form.querySelector('[data-ub-form-error-text]'),
        categories: q('[data-product-categories]'), base: q('#product-base-unit'), baseText: q('[data-product-base-text]'),
        units: q('[data-product-units]'), unitsError: q('[data-product-units-error]'), addUnit: q('[data-product-unit-add]'),
        save: q('[data-product-save]'), error: q('[data-product-error]'), status: q('[data-product-status]'),
        toggleOpen: q('[data-product-toggle-open]'), toggleForm: q('[data-product-toggle-form]'), toggleText: q('[data-product-toggle-text]'),
        toggleSubmit: q('[data-product-toggle-submit]'), toggleDialog: q('#product-toggle'),
        stock: q('[data-product-stock]'), avg: q('[data-product-avg]'), code: q('[data-product-code]'),
        history: q('[data-product-history]'), historyEmpty: q('[data-product-history-empty]'),
        convDialog: q('#product-conversion'), convForm: q('[data-product-conversion-form]'), convUnits: q('[data-conversion-units]'),
    };
    let product = null;
    let saving = false;
    let dirty = false;

    function unitRow(unit = null) {
        const node = fromTemplate('product-unit-row');
        node.dataset.id = unit ? String(unit.id) : '';
        ['name', 'factor', 'price'].forEach((key) => {
            const input = node.querySelector(`[data-unit="${key}"]`);
            input.id = uid(`unit-${key}`);
            node.querySelector(`[data-label="${key}"]`).htmlFor = input.id;
        });
        const name = node.querySelector('[data-unit="name"]');
        if (unit) {
            name.value = unit.unit_name;
            name.disabled = true; // an existing unit keeps its name; remove it and add another to rename
            node.querySelector('[data-unit="factor"]').value = String(unit.conversion_factor);
            node.querySelector('[data-unit="price"]').value = String(Number(unit.selling_price));
        } else {
            const used = new Set([el.base.value, ...[...el.units.querySelectorAll('[data-unit="name"]')].map((s) => s.value)]);
            name.value = ['crate', 'pack', 'bottle', 'can'].find((n) => !used.has(n)) || 'crate';
            node.querySelector('[data-unit="price"]').placeholder = 'Base price × units';
        }
        node.querySelector('[data-unit-remove]').addEventListener('click', () => {
            if (node.dataset.id) {
                node.hidden = true;
                node.dataset.remove = '1';
            } else {
                node.remove();
            }
            dirty = true;
            el.addUnit.focus();
        });
        return node;
    }

    function units() {
        return [...el.units.querySelectorAll('.ub-unit-row')].map((row) => {
            const rowId = Number(row.dataset.id) || 0;
            const entry = {
                name: row.querySelector('[data-unit="name"]').value,
                factor: row.querySelector('[data-unit="factor"]').value.trim(),
                price: row.querySelector('[data-unit="price"]').value.replace(/,/g, '').trim(),
            };
            if (rowId) entry.id = rowId;
            if (row.dataset.remove === '1') entry.remove = true;
            return entry;
        });
    }

    function fillForm(p) {
        const set = (name, value) => { form.elements[name].value = value ?? ''; };
        set('name', p.name);
        set('category_id', String(p.category_id));
        set('brand', p.brand);
        set('barcode', p.barcode);
        set('base_unit', p.base_unit);
        set('status', p.status);
        set('purchase_price', String(Number(p.purchase_price)));
        set('selling_price', String(Number(p.selling_price)));
        set('min_stock', String(p.min_stock));
        set('expiry_date', p.expiry_date ? String(p.expiry_date).slice(0, 10) : '');
        el.units.replaceChildren(...(p.units || []).filter((u) => !u.is_base).map(unitRow));
        el.baseText.textContent = UNIT_LABEL[p.base_unit] || p.base_unit;
        el.stock.textContent = plural(p.quantity_in_stock, p.base_unit);
        el.avg.textContent = Number(p.avg_cost) > 0 ? `${money(p.avg_cost)} per ${p.base_unit}` : '–';
        el.code.textContent = p.product_code || '';
        el.status.className = `ub-badge ub-badge--${(STATUS[p.status] || ['neutral'])[0]}`;
        el.status.textContent = (STATUS[p.status] || ['', p.status])[1];
        const active = p.status === 'active';
        el.toggleOpen.querySelector('span').textContent = active ? 'Deactivate' : 'Activate';
        el.toggleDialog.querySelector('.ub-card__title, h2').textContent = active ? 'Deactivate product' : 'Activate product';
        el.toggleText.textContent = active
            ? `${p.name} will no longer be offered at the point of sale. Its stock, history and past sales stay unchanged.`
            : `${p.name} will be offered at the point of sale again.`;
        el.toggleSubmit.querySelector('span').textContent = active ? 'Deactivate' : 'Activate';
        if (el.convUnits) {
            el.convUnits.replaceChildren(...(p.units || []).map((u) => {
                const option = document.createElement('option');
                option.value = String(u.id);
                option.textContent = u.is_base ? `${u.unit_name} (base unit)` : `${u.unit_name} of ${number(u.conversion_factor)} ${p.base_unit}`;
                return option;
            }));
            syncConversion();
        }
        dirty = false;
    }

    async function load() {
        el.error.hidden = true;
        try {
            const [response] = await Promise.all([api(`products/${id}`), categoriesReady]);
            product = response.data;
            fillForm(product);
            form.hidden = false;
            form.removeAttribute('aria-busy');
            if (canConvert) loadHistory();
        } catch (error) {
            if (error?.isSessionExpired) return;
            form.hidden = true;
            el.error.hidden = false;
        }
    }

    async function loadHistory() {
        try {
            const rows = (await api('product-units/history', { query: { limit: 200 } })).data.filter((h) => Number(h.product_id) === id);
            el.history.replaceChildren(...rows.map((h) => {
                const node = fromTemplate('product-history-item');
                const before = h.previous_factor !== null && h.previous_factor !== undefined
                    ? `${number(h.previous_factor)} at ${money(h.previous_price)} → ` : '';
                return fill(node, {
                    what: `${h.unit_name}: ${before}${number(h.conversion_factor)} at ${money(h.selling_price)}`,
                    sub: [dateTimeText(h.changed_at), h.changed_by_name, h.reason].filter(Boolean).join(' · '),
                    value: '',
                });
            }));
            el.historyEmpty.hidden = rows.length > 0;
        } catch { /* the card stays empty; the form still works */ }
    }

    function syncConversion() {
        const unit = (product?.units || []).find((u) => String(u.id) === el.convUnits.value);
        if (!unit) return;
        el.convForm.elements.factor.value = String(unit.conversion_factor);
        el.convForm.elements.factor.readOnly = !!unit.is_base;
        el.convForm.elements.price.value = String(Number(unit.selling_price));
    }

    function showErrors(error) {
        let first = null;
        Object.entries(error.errors || {}).forEach(([name, messages]) => {
            const message = [].concat(messages)[0];
            if (name === 'units' || name.startsWith('units.')) {
                el.unitsError.textContent = message;
                el.unitsError.hidden = false;
                first ||= el.addUnit;
                return;
            }
            const input = form.elements[name];
            if (input) { fieldError(input, message); first ||= input; }
        });
        if (first) first.focus();
        else { el.alertText.textContent = error.message || 'The product could not be saved. Try again.'; el.alert.hidden = false; el.alert.focus?.(); }
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (saving) return;
        clearFieldErrors(form);
        el.alert.hidden = true;
        el.unitsError.hidden = true;
        const body = Object.fromEntries(['name', 'category_id', 'brand', 'barcode', 'base_unit', 'status', 'purchase_price', 'selling_price', 'min_stock', 'expiry_date']
            .map((name) => [name, form.elements[name].value.replace(name.endsWith('_price') ? /,/g : /$^/, '').trim()]));
        body.units = units();
        saving = true;
        el.save.disabled = true;
        el.save.setAttribute('aria-busy', 'true');
        try {
            const response = await api(id ? `products/${id}` : 'products', { method: id ? 'PUT' : 'POST', body });
            dirty = false;
            if (!id) {
                window.location.assign(`/products/${response.data.id}?created=1`);
                return;
            }
            product = response.data;
            fillForm(product);
            toast('Changes saved.', { variant: 'success' });
        } catch (error) {
            if (error?.isSessionExpired) return;
            showErrors(error);
        } finally {
            saving = false;
            el.save.disabled = false;
            el.save.removeAttribute('aria-busy');
        }
    });
    form.addEventListener('input', () => { dirty = true; });
    form.addEventListener('change', () => { dirty = true; });
    el.base.addEventListener('change', () => { el.baseText.textContent = UNIT_LABEL[el.base.value] || el.base.value; });
    el.addUnit.addEventListener('click', () => {
        const row = unitRow();
        el.units.append(row);
        dirty = true;
        row.querySelector('[data-unit="name"]').focus();
    });
    window.addEventListener('beforeunload', (event) => { if (dirty && !saving) { event.preventDefault(); event.returnValue = ''; } });

    el.toggleForm?.addEventListener('ub:api-success', (event) => {
        el.toggleDialog.close();
        product = event.detail.data;
        fillForm(product);
        toast(product.status === 'active' ? 'Product activated.' : 'Product deactivated.', { variant: 'success' });
    });
    el.convUnits?.addEventListener('change', syncConversion);
    el.convForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const f = el.convForm;
        const submit = f.querySelector('[type="submit"]');
        if (submit.disabled) return;
        clearFieldErrors(f);
        const alert = f.querySelector('[data-ub-form-error]');
        alert.hidden = true;
        submit.disabled = true;
        try {
            await api(`product-units/${f.elements.unit.value}/conversion`, { method: 'PUT', body: {
                factor: f.elements.factor.value.trim(), price: f.elements.price.value.replace(/,/g, '').trim(), reason: f.elements.reason.value.trim(),
            } });
            el.convDialog.close();
            f.elements.reason.value = '';
            toast('Conversion saved and recorded in the history.', { variant: 'success' });
            await load();
        } catch (error) {
            if (error?.isSessionExpired) return;
            const entries = Object.entries(error.errors || {});
            entries.forEach(([name, messages]) => { if (f.elements[name]) fieldError(f.elements[name], [].concat(messages)[0]); });
            if (!entries.length) { alert.querySelector('[data-ub-form-error-text]').textContent = error.message || 'The change could not be saved.'; alert.hidden = false; }
        } finally {
            submit.disabled = false;
        }
    });
    q('[data-product-retry]')?.addEventListener('click', load);

    const categoriesReady = allCategories().then((rows) => fillCategorySelect(el.categories, rows)).catch(() => {});
    if (new URLSearchParams(window.location.search).get('created') === '1') {
        toast('Product created.', { variant: 'success' });
        window.history.replaceState(null, '', window.location.pathname);
    }
    if (id) load();
}

// ================================================================== categories
const categoriesRoot = document.querySelector('[data-ub-categories]');
if (categoriesRoot) initCategories(categoriesRoot);

function initCategories(root) {
    const dialog = document.getElementById('category-dialog');
    const form = document.querySelector('[data-category-form]');
    const toggleDialog = document.getElementById('category-toggle');
    const toggleForm = document.querySelector('[data-category-toggle-form]');
    const rows = new Map();

    const page = createListPage({
        root, endpoint: 'categories', noun: ['category', 'categories'],
        bulk: { label: (c) => c.name, toggle: (c) => `categories/${c.id}/toggle` },
        // The categories API has no text search: the list is searched in the page (local mode).
        local: { search: (c) => [c.name, c.description].join(' ') },
        render: (c) => {
            rows.set(String(c.id), c);
            const node = fromTemplate('categories-row');
            fill(node, { name: c.name, description: c.description || '', count: number(c.product_count) });
            node.querySelector('[data-slot="status"]').append(statusBadge(c.status));
            const edit = node.querySelector('[data-category-edit]');
            edit.dataset.id = String(c.id);
            edit.dataset.ubOpen = 'category-dialog';
            edit.setAttribute('aria-label', `Edit ${c.name}`);
            const view = node.querySelector('[data-row-view]');
            view.href = `/products?category=${c.id}`;
            view.setAttribute('aria-label', `View the products in ${c.name}`);
            const toggle = node.querySelector('[data-category-toggle]');
            const active = c.status === 'active';
            toggle.dataset.id = String(c.id);
            toggle.dataset.ubOpen = 'category-toggle';
            toggle.title = active ? 'Deactivate' : 'Activate';
            toggle.classList.toggle('ub-row-action--danger', active);
            toggle.querySelector('use').setAttribute('href', `#i-${active ? 'ban' : 'circle-check'}`);
            toggle.setAttribute('aria-label', `${active ? 'Deactivate' : 'Activate'} ${c.name}`);
            return node;
        },
    });

    function prepare(category) {
        clearFieldErrors(form);
        form.querySelector('[data-ub-form-error]').hidden = true;
        form.dataset.ubApi = category ? `PUT categories/${category.id}` : 'POST categories';
        form.elements.name.value = category?.name || '';
        form.elements.description.value = category?.description || '';
        dialog.querySelector('h2').textContent = category ? `Edit ${category.name}` : 'New category';
    }

    root.querySelector('[data-category-new]').addEventListener('click', () => { prepare(null); dialog.showModal(); form.elements.name.focus(); });
    root.addEventListener('click', (event) => {
        const edit = event.target.closest('[data-category-edit]');
        if (edit) prepare(rows.get(edit.dataset.id));
        const toggle = event.target.closest('[data-category-toggle]');
        if (toggle) {
            const c = rows.get(toggle.dataset.id);
            const active = c.status === 'active';
            toggleForm.dataset.ubApi = `POST categories/${c.id}/toggle`;
            toggleDialog.querySelector('h2').textContent = active ? `Deactivate ${c.name}` : `Activate ${c.name}`;
            toggleForm.querySelector('[data-category-toggle-text]').textContent = active
                ? `${c.name} will no longer be offered for new products. Its ${number(c.product_count)} products keep it.`
                : `${c.name} can be chosen for products again.`;
            toggleForm.querySelector('[data-category-toggle-submit] span').textContent = active ? 'Deactivate' : 'Activate';
        }
    });
    form.addEventListener('ub:api-success', (event) => {
        dialog.close();
        toast(form.dataset.ubApi.startsWith('PUT') ? 'Category saved.' : `Category ${event.detail.data.name} added.`, { variant: 'success' });
        page.load();
    });
    toggleForm.addEventListener('ub:api-success', (event) => {
        toggleDialog.close();
        toast(event.detail.data.status === 'active' ? 'Category activated.' : 'Category deactivated.', { variant: 'success' });
        page.load();
    });
    page.load();
}
