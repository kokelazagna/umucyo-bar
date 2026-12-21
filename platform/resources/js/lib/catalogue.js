// Product picker shared by the POS (F2a) and the table tab (F2b): the catalogue from GET pos/products
// (pages of 100, searched locally), category chips, tiles, the unit picker and the scanner search.
// Markup: resources/views/pos/partials/catalogue.blade.php and partials/templates.blade.php.
import { loadCatalogue, kept, waitingStock } from '../offline';
import { money, number } from './format';
import { fromTemplate, fill, debounce } from './dom';

const STEP = 60; // tiles drawn at once: a cheap phone needs more than a second for 500 (performance F5)

/**
 * @param {object} options
 * @param {(product: object) => number} options.reserved  base units already taken by the current order
 * @param {(product: object, unit: object) => void} options.onPick
 * @param {() => void} [options.onLoaded]
 */
export function createCatalogue({ reserved = () => 0, onPick, onLoaded = () => {} }) {
    const q = (selector) => document.querySelector(selector);
    const el = {
        tiles: q('[data-pos-tiles]'), chips: q('[data-pos-categories]'), count: q('[data-pos-count]'),
        search: q('[data-pos-search]'), searchForm: q('[data-pos-search-form]'),
        first: q('[data-pos-first]'), more: q('[data-pos-more]'),
        noResults: q('[data-pos-no-results]'), noProducts: q('[data-pos-no-products]'), loadError: q('[data-pos-load-error]'),
        unitsDialog: q('#pos-units'), units: q('[data-pos-units]'), unitsProduct: q('[data-pos-units-product]'),
        live: q('[data-pos-live]'),
    };
    const state = { products: [], category: 0, query: '', shown: STEP };
    const drawn = new Map(); // product id → its tile, until the products are loaded again

    async function load() {
        el.loadError.hidden = true;
        el.tiles.setAttribute('aria-busy', 'true');
        try {
            const all = await loadCatalogue().catch(async (error) => {
                const last = error?.isNetwork ? await kept('catalogue') : null; // F7: the copy on this device
                if (!last) throw error;
                return last;
            });
            // Sales waiting on this device have left the fridge, whatever the server still counts.
            const used = waitingStock();
            state.products = all.map((p) => (used.has(p.id) ? { ...p, stock: Math.max(0, p.stock - used.get(p.id)) } : p));
            drawn.clear();
            renderChips();
            render();
            onLoaded();
        } catch (error) {
            if (error?.isSessionExpired) return;
            el.tiles.replaceChildren();
            el.more.hidden = true;
            el.loadError.hidden = false;
        } finally {
            el.tiles.removeAttribute('aria-busy');
            el.first?.removeAttribute('data-pos-first'); // the order panel may show now (it would jump before)
        }
    }

    function renderChips() {
        const counts = new Map();
        state.products.forEach((p) => counts.set(p.category.id, { name: p.category.name, n: (counts.get(p.category.id)?.n || 0) + 1 }));
        const chip = (id, label, n) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'ub-chip';
            button.dataset.category = String(id);
            button.setAttribute('aria-pressed', String(state.category === id));
            const text = document.createElement('span');
            text.textContent = label;
            const count = document.createElement('span');
            count.className = 'ub-chip__count ub-num';
            count.textContent = String(n);
            button.append(text, count);
            return button;
        };
        const sorted = [...counts.entries()].sort((a, b) => a[1].name.localeCompare(b[1].name));
        el.chips.replaceChildren(chip(0, 'All', state.products.length), ...sorted.map(([id, c]) => chip(id, c.name, c.n)));
        el.chips.hidden = state.products.length === 0;
    }

    function matches(product) {
        if (state.category && product.category.id !== state.category) return false;
        const query = state.query.trim().toLowerCase();
        if (!query) return true;
        return [product.name, product.code, product.brand].some((v) => (v || '').toLowerCase().includes(query))
            || (product.barcode || '') === state.query.trim();
    }

    const available = (product) => product.stock - reserved(product);

    /** The tiles show the product, not the order: a changed order needs no drawing here. */
    function render() {
        const list = state.products.filter(matches);
        el.tiles.replaceChildren(...list.slice(0, state.shown).map((product) => {
            if (!drawn.has(product.id)) drawn.set(product.id, tile(product));
            return drawn.get(product.id);
        }));
        const rest = list.length - state.shown;
        el.more.hidden = rest <= 0;
        el.more.querySelector('span').textContent = `Show ${number(Math.min(STEP, rest))} more of ${number(Math.max(0, rest))}`;
        el.noProducts.hidden = state.products.length > 0;
        el.noResults.hidden = state.products.length === 0 || list.length > 0;
        el.count.textContent = state.products.length ? `${number(list.length)} of ${number(state.products.length)} products` : '';
    }

    /** A new search or category starts at the top again. */
    function renderFromTop() {
        state.shown = STEP;
        render();
    }

    function showMore() {
        const next = el.tiles.children.length;
        state.shown += STEP;
        render();
        return el.tiles.children[next];
    }

    function tile(product) {
        const node = fromTemplate('pos-tile');
        const first = product.units[0];
        const out = product.stock <= 0;
        fill(node, {
            name: product.name,
            meta: product.units.length > 1 ? `${product.category.name} · ${product.units.length} units` : product.category.name,
            price: `${money(first.price)} / ${first.name}`,
        });
        const stock = node.querySelector('[data-slot="stock"]');
        if (out) stock.append(badge('danger', 'Out of stock'));
        else if (product.low_stock) stock.append(badge('warning', `${number(product.stock)} left`));
        else stock.textContent = `${number(product.stock)} ${product.base_unit}`;
        node.disabled = out;
        node.classList.toggle('ub-product-tile--out', out);
        node.dataset.product = String(product.id);
        return node;
    }

    function badge(variant, text) {
        const span = document.createElement('span');
        span.className = `ub-badge ub-badge--${variant}`;
        span.textContent = text;
        return span;
    }

    function choose(product) {
        if (product.units.length === 1) { onPick(product, product.units[0]); return; }
        el.unitsProduct.textContent = product.name;
        el.units.replaceChildren(...product.units.map((unit) => {
            const node = fromTemplate('pos-unit');
            const left = Math.floor(available(product) / unit.factor);
            fill(node, { name: unit.name, price: money(unit.price), meta: unit.factor > 1 ? `${unit.factor} ${product.base_unit} · ${number(Math.max(0, left))} available` : `${number(Math.max(0, left))} available` });
            node.disabled = left <= 0;
            node.addEventListener('click', () => { el.unitsDialog.close(); onPick(product, unit); });
            return node;
        }));
        el.unitsDialog.showModal();
    }

    const announceSoon = debounce((text) => { el.live.textContent = text; }, 50);

    el.search.addEventListener('input', () => { state.query = el.search.value; renderFromTop(); });
    el.searchForm.addEventListener('submit', (event) => {
        event.preventDefault();
        // A scanner types the barcode and Enter: add the single exact match.
        const text = el.search.value.trim();
        const exact = state.products.filter((p) => (p.barcode && p.barcode === text) || (p.code && p.code.toLowerCase() === text.toLowerCase()));
        const list = exact.length ? exact : state.products.filter(matches);
        if (list.length === 1 && list[0].stock > 0) {
            choose(list[0]);
            el.search.value = '';
            state.query = '';
            renderFromTop();
        }
    });
    el.chips.addEventListener('click', (event) => {
        const chip = event.target.closest('[data-category]');
        if (!chip) return;
        state.category = Number(chip.dataset.category);
        el.chips.querySelectorAll('[data-category]').forEach((c) => c.setAttribute('aria-pressed', String(c === chip)));
        renderFromTop();
    });
    el.tiles.addEventListener('click', (event) => {
        const button = event.target.closest('[data-product]');
        if (!button || button.disabled) return;
        choose(state.products.find((p) => p.id === Number(button.dataset.product)));
    });

    el.more.addEventListener('click', () => showMore()?.focus({ preventScroll: true }));
    // Beside the order panel (wide screens) the list goes on by itself; on a phone the panel is under it and must stay reachable.
    const beside = window.matchMedia('(min-width: 1024px)');
    const near = new IntersectionObserver((entries) => {
        if (!entries.at(-1).isIntersecting || !beside.matches || el.more.hidden) return;
        showMore();
        near.unobserve(el.more); // asks again, in case the button is still near
        near.observe(el.more);
    }, { rootMargin: '600px' });
    near.observe(el.more);

    return {
        load,
        products: () => state.products,
        find: (id) => state.products.find((p) => p.id === id),
        available,
        announce: (text) => announceSoon(text),
        focusSearch: () => el.search.focus(),
    };
}
