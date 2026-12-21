// F4b inventory (D-078/D-079): stock levels, movements and adjustments over the accepted B5 API, and the
// adjustment dialog. Stock is always in the base unit; every figure is shown as the server answers it.
import { api } from '../api';
import { toast } from '../ui/toast';
import { money, number, dateTimeText } from '../lib/format';
import { fromTemplate, fill, fieldError, clearFieldErrors } from '../lib/dom';
import { createListPage } from '../lib/list-page';
import { fetchAll } from '../lib/fetch-all';
import { hold, release } from '../lib/leave';

const TYPES = {
    purchase: ['success', 'Purchase'], purchase_cancel: ['warning', 'Purchase cancelled'], sale: ['info', 'Sale'],
    sale_cancel: ['warning', 'Sale cancelled'], damaged: ['danger', 'Damaged'], expired: ['danger', 'Expired'],
    missing: ['danger', 'Missing'], returned: ['success', 'Returned'], correction: ['neutral', 'Correction'],
};

function badge([variant, label]) {
    const span = document.createElement('span');
    span.className = `ub-badge ub-badge--${variant}`;
    span.textContent = label;
    return span;
}

const plural = (qty, unit) => `${number(qty)} ${unit}`;
const signed = (qty, unit) => `${Number(qty) > 0 ? '+' : Number(qty) < 0 ? '−' : ''}${number(Math.abs(Number(qty)))} ${unit}`;

const root = document.querySelector('[data-ub-inventory]');
if (root) {
    // All products (the movements filter also lists inactive ones); the dialog offers active ones only.
    const products = fetchAll('products').then((rows) => rows.sort((a, b) => a.name.localeCompare(b.name)));
    const lists = { stock: initStock, movements: initMovements, adjustments: initAdjustments };
    const list = lists[root.dataset.ubInventory]?.(root, products);
    initAdjustDialog(products, list);
}

// ------------------------------------------------------------------ stock
function initStock(root) {
    const page = createListPage({
        root, endpoint: 'products', noun: ['product', 'products'],
        render: (p) => {
            const node = fromTemplate('stock-row');
            const extra = (p.units || []).filter((u) => !u.is_base);
            fill(node, {
                name: p.name,
                meta: [p.category_name, p.brand].filter(Boolean).join(' · '),
                code: p.product_code || '–',
                stock: plural(p.quantity_in_stock, p.base_unit),
                min: plural(p.min_stock, p.base_unit),
                units: extra.length ? extra.map((u) => `${u.unit_name} of ${number(u.conversion_factor)}`).join(', ') : '–',
                avg: Number(p.avg_cost) > 0 ? `${money(p.avg_cost)} / ${p.base_unit}` : '–',
            });
            node.querySelector('a').href = `/products/${p.id}`;
            const qty = Number(p.quantity_in_stock);
            if (qty <= 0) node.querySelector('[data-slot="state"]').append(badge(['danger', 'Out of stock']));
            else if (qty <= Number(p.min_stock)) node.querySelector('[data-slot="state"]').append(badge(['warning', 'Low']));
            const adjust = node.querySelector('[data-adjust-row]');
            adjust.dataset.productId = String(p.id);
            adjust.setAttribute('aria-label', `Adjust the stock of ${p.name}`);
            const view = node.querySelector('[data-row-view]');
            view.href = `/inventory/movements?product=${p.id}`;
            view.setAttribute('aria-label', `View the stock movements of ${p.name}`);
            return node;
        },
    });
    page.load();
    return page;
}

// ------------------------------------------------------------------ movements
function referenceNode(m) {
    const ref = m.reference_type;
    const id = m.reference_id;
    if (ref === 'purchase' && id) return link(`/purchases/${id}`, `Purchase #${id}`);
    if (ref === 'sale' && id) return link(`/sales/${id}`, `Sale #${id}`);
    const span = document.createElement('span');
    span.className = 'ub-muted';
    span.textContent = ref === 'adjustment' ? 'Adjustment' : (ref ? `${ref}${id ? ` #${id}` : ''}` : '–');
    return span;
}

function link(href, text) {
    const a = document.createElement('a');
    a.className = 'ub-link';
    a.href = href;
    a.textContent = text;
    return a;
}

function initMovements(root, products) {
    const select = root.querySelector('[data-inventory-products]');
    const wanted = new URLSearchParams(window.location.search).get('product') || '';
    const page = createListPage({
        root, endpoint: 'stock/movements', noun: ['movement', 'movements'],
        render: (m) => {
            const node = fromTemplate('movement-row');
            fill(node, {
                date: dateTimeText(m.created_at),
                product: m.product_name,
                reason: m.reason || '',
                change: signed(m.quantity_change, m.base_unit),
                balance: plural(m.balance_after, m.base_unit),
                user: m.user_name || '',
            });
            node.querySelector('[data-slot="type"]').append(badge(TYPES[m.movement_type] || ['neutral', m.movement_type]));
            node.querySelector('[data-slot="reference"]').append(referenceNode(m));
            return node;
        },
    });
    // The first load waits for the product options, so a product filter from the URL is kept.
    products.then((rows) => {
        rows.forEach((p) => select.add(new Option(p.name, String(p.id))));
        select.value = wanted;
    }).catch(() => {}).finally(() => page.load());
    return page;
}

// ------------------------------------------------------------------ adjustments
function initAdjustments(root) {
    const page = createListPage({
        root, endpoint: 'stock/adjustments', noun: ['adjustment', 'adjustments'],
        render: (a) => {
            const node = fromTemplate('adjustment-row');
            fill(node, {
                date: dateTimeText(a.created_at),
                product: a.product_name,
                reason: a.reason || '',
                change: signed(a.direction === 'increase' ? a.base_quantity : -a.base_quantity, a.base_unit),
                value: money(a.value),
                user: a.user_name || '',
            });
            node.querySelector('[data-slot="type"]').append(badge(TYPES[a.adjustment_type] || ['neutral', a.adjustment_type]));
            return node;
        },
    });
    page.load();
    return page;
}

// ------------------------------------------------------------------ adjustment dialog
function initAdjustDialog(productsReady, list) {
    const dialog = document.getElementById('stock-adjust');
    if (!dialog) return;
    const form = dialog.querySelector('[data-adjust-form]');
    const f = form.elements;
    const productSelect = form.querySelector('[data-adjust-products]');
    const unitSelect = form.querySelector('[data-adjust-units]');
    const directionField = form.querySelector('[data-adjust-direction]').closest('.ub-field');
    const preview = form.querySelector('[data-adjust-preview]');
    const submit = form.querySelector('[data-adjust-submit]');
    const alert = form.querySelector('[data-ub-form-error]');
    let products = [];
    let saving = false;

    productsReady.then((rows) => {
        products = rows.filter((p) => p.status === 'active');
        products.forEach((p) => productSelect.add(new Option(`${p.name} (${number(p.quantity_in_stock)} ${p.base_unit})`, String(p.id))));
    }).catch(() => { showAlert('The products could not be loaded. Close the dialog and try again.'); });

    const product = () => products.find((p) => String(p.id) === productSelect.value);
    const unit = () => (product()?.units || []).find((u) => String(u.id) === unitSelect.value);
    const direction = () => ({ damaged: 'decrease', expired: 'decrease', missing: 'decrease', returned: 'increase' }[f.type.value] || f.direction.value);

    function fillUnits() {
        const p = product();
        unitSelect.replaceChildren(...(p?.units || []).map((u) => new Option(u.is_base ? u.unit_name : `${u.unit_name} of ${number(u.conversion_factor)} ${p.base_unit}`, String(u.id))));
        renderPreview();
    }

    function renderPreview() {
        directionField.hidden = f.type.value !== 'correction';
        const p = product();
        const u = unit();
        const qty = Number(f.quantity.value);
        if (!p || !u || !Number.isInteger(qty) || qty < 1) { preview.hidden = true; return; }
        const base = qty * Number(u.conversion_factor);
        const now = Number(p.quantity_in_stock);
        const after = direction() === 'increase' ? now + base : now - base;
        preview.hidden = false;
        preview.classList.toggle('ub-adjust-preview--refused', after < 0);
        preview.textContent = after < 0
            ? `Preview: removing ${plural(base, p.base_unit)} would take ${p.name} below zero (${plural(now, p.base_unit)} in stock). The server will refuse it.`
            : `Preview: ${direction() === 'increase' ? 'adds' : 'removes'} ${plural(base, p.base_unit)}; ${p.name} goes from ${plural(now, p.base_unit)} to ${plural(after, p.base_unit)}.`;
    }

    function showAlert(message) {
        alert.querySelector('[data-ub-form-error-text]').textContent = message;
        alert.hidden = false;
    }

    function reset(productId = '') {
        form.reset();
        clearFieldErrors(form);
        alert.hidden = true;
        productSelect.value = productId;
        fillUnits();
    }

    // "Adjust" on a stock row and "New adjustment" open the same dialog (data-ub-open); this runs first.
    document.addEventListener('click', (event) => {
        const opener = event.target.closest('[data-adjust-row], [data-adjust-new]');
        if (opener) reset(opener.dataset.productId || '');
    });
    productSelect.addEventListener('change', fillUnits);
    [unitSelect, f.type, f.direction].forEach((el) => el.addEventListener('change', renderPreview));
    f.quantity.addEventListener('input', renderPreview);
    dialog.addEventListener('cancel', (event) => { if (saving) event.preventDefault(); });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (saving) return;
        clearFieldErrors(form);
        alert.hidden = true;
        saving = true;
        hold(submit);
        const body = {
            product_id: productSelect.value, unit_id: unitSelect.value, quantity: f.quantity.value.trim(),
            type: f.type.value, direction: direction(), reason: f.reason.value.trim(),
        };
        try {
            await api('stock/adjustments', { method: 'POST', body });
            dialog.close();
            const p = product();
            toast(`Adjustment saved${p ? ` for ${p.name}` : ''}. The movement is recorded.`, { variant: 'success' });
            // The stock in the product picker changed: reload the page's data.
            const fresh = await fetchAll('products', { status: 'active' }).catch(() => null);
            if (fresh) {
                products = fresh.sort((a, b) => a.name.localeCompare(b.name));
                productSelect.replaceChildren(productSelect.options[0], ...products.map((x) => new Option(`${x.name} (${number(x.quantity_in_stock)} ${x.base_unit})`, String(x.id))));
            }
            list?.load();
        } catch (error) {
            if (error?.isSessionExpired) return;
            if (error?.isValidation) {
                let first = null;
                Object.entries(error.errors || {}).forEach(([name, messages]) => {
                    const input = f[name];
                    if (input) { fieldError(input, [].concat(messages)[0]); first ||= input; }
                });
                if (first) first.focus(); else showAlert(error.message);
            } else if (error?.isNetwork || (error?.status ?? 0) >= 500) {
                // F4-1: no client_id, so never retry by itself. The list is reloaded to show whether it was saved.
                showAlert('The answer was lost. Check the list (now reloaded) before saving again, so the adjustment is not recorded twice.');
                list?.load();
            } else {
                showAlert(error?.message || 'The adjustment could not be saved. Try again.');
            }
        } finally {
            saving = false;
            release(submit);
        }
    });
}
