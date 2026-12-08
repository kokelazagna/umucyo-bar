// F3 dashboard (D-074/D-075). Every figure is shown as GET /api/v1/dashboard?period= answers it;
// the open-tab total is the same display sum of server amounts as the F2b floor. Blocks the role may
// not see are not in the page (Blade @can) and not in the answer (B9 V5).
// Refresh: on load, on a period change, on "Refresh", when the browser tab becomes visible again
// and every 2 minutes while visible (D-075). Offline: the last figures stay, marked with their time.
import { api } from '../api';
import { toast } from '../ui/toast';
import { money, number, cents, compact } from '../lib/format';
import { fromTemplate, fill } from '../lib/dom';

const PERIODS = ['today', 'yesterday', 'this_week', 'this_month'];
const STATUS = { completed: ['success', 'Completed'], cancelled: ['danger', 'Cancelled'], open: ['primary', 'Open tab'] };
const REFRESH_MS = 120000;
const amount = (value) => number(value); // stat values: the unit "RWF" is printed beside them
const hhmm = (value) => String(value || '').slice(11, 16);
const day = new Intl.DateTimeFormat('en-GB', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' });
const dateText = (ymd) => {
    const m = String(ymd || '').match(/^(\d{4})-(\d{2})-(\d{2})/);
    return m ? day.format(new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]))) : '';
};

function initDashboard(page) {
    const q = (selector) => document.querySelector(selector);
    const qa = (selector) => [...document.querySelectorAll(selector)];
    const el = {
        body: q('[data-dash-body]'), error: q('[data-dash-error]'), offline: q('[data-dash-offline]'), offlineTime: q('[data-dash-offline-time]'),
        updated: q('[data-dash-updated]'), periods: q('[data-dash-periods]'), range: q('[data-dash-range]'), chart: q('[data-dash-chart]'),
        cashText: q('[data-dash-cash-text]'), cashOpen: q('[data-dash-cash-open]'), tabs: q('[data-dash-tabs]'), tabsNote: q('[data-dash-tabs-note]'),
        recent: q('[data-dash-recent]'), recentEmpty: q('[data-dash-recent-empty]'), low: q('[data-dash-low]'), lowEmpty: q('[data-dash-low-empty]'),
        lowCount: q('[data-dash-low-count]'), categories: q('[data-dash-categories]'), categoriesEmpty: q('[data-dash-categories-empty]'),
        dialog: q('#pos-open-session'), openForm: q('#pos-open-session-form'), opening: q('#pos-opening'),
    };
    const params = new URLSearchParams(window.location.search);
    const state = {
        period: el.periods && (PERIODS.includes(params.get('period')) || params.get('period') === 'custom') ? params.get('period') : 'today',
        from: params.get('from') || '', to: params.get('to') || '',
        loaded: false, loading: false, updatedAt: null, timer: null,
    };

    async function load() {
        if (state.loading) return;
        if (!navigator.onLine) { renderConnection(); return; }
        state.loading = true;
        el.body.setAttribute('aria-busy', 'true');
        try {
            const query = !el.periods ? {} : (state.period === 'custom' ? { period: 'custom', from: state.from, to: state.to || state.from } : { period: state.period });
            const [dash, tables] = await Promise.all([
                api('dashboard', { query }),
                el.tabs ? api('tables').catch((error) => (error?.isSessionExpired ? Promise.reject(error) : null)) : Promise.resolve(null),
            ]);
            render(dash.data, tables);
            state.loaded = true;
            state.updatedAt = new Date();
            el.error.hidden = true;
            el.body.hidden = false;
        } catch (error) {
            if (error?.isSessionExpired) return;
            if (error?.isValidation && state.period === 'custom') {
                // D-085: a refused range is explained beside the dates; the figures shown stay.
                // On a first load (a bad range in the URL) the page falls back to today.
                customError(error.message);
                if (!state.loaded) {
                    state.period = 'today';
                    const url = new URL(window.location.href);
                    ['period', 'from', 'to'].forEach((name) => url.searchParams.delete(name));
                    window.history.replaceState(null, '', url);
                    window.setTimeout(load, 0);
                }
                return;
            }
            if (!state.loaded) { el.body.hidden = true; el.error.hidden = false; }
            else toast('The dashboard could not be refreshed. The figures shown are from the last update.', { variant: 'warning' });
        } finally {
            state.loading = false;
            el.body.removeAttribute('aria-busy');
            renderUpdated();
        }
    }

    function render(data, tables) {
        if (el.periods) renderFigures(data);
        if (el.chart) renderChart(data.chart || []);
        renderCash(data.cash_session);
        if (el.tabs) renderTabs(tables);
        if (el.recent) renderRecent(data.recent_sales || []);
        renderLow(data.low_stock || { count: 0, items: [] });
        renderStock(data.stock || {}, data.categories || []);
    }

    function renderFigures(data) {
        const f = data.figures || {};
        const p = data.period || {};
        el.periods.querySelectorAll('[data-period]').forEach((chip) => chip.setAttribute('aria-pressed', String(chip.dataset.period === state.period)));
        el.range.textContent = p.from === p.to ? dateText(p.from) : `${dateText(p.from)} – ${dateText(p.to)}`;
        const notes = {
            sales: Number(f.sales_n) ? `${number(f.sales_n)} completed ${Number(f.sales_n) === 1 ? 'sale' : 'sales'}` : 'No completed sales in this period',
            gross: 'Sales less the cost of the items sold',
            expenses: 'Recorded expenses in the period',
            net: cents(f.net) < 0 ? 'Loss: gross profit less expenses' : 'Gross profit less expenses',
        };
        Object.entries(notes).forEach(([key, note]) => {
            const card = page.querySelector(`[data-dash-figure="${key}"]`);
            fill(card, { value: amount(f[key]), note });
            card.classList.toggle('ub-dash__figure--loss', key === 'net' && cents(f.net) < 0);
        });
        page.querySelectorAll('[data-dash-more]').forEach((dd) => { dd.textContent = money(f[dd.dataset.dashMore]); });
    }

    // Same markup, scale and accessible table as x-ui.chart-bar (bars start at zero, "nice" top of scale).
    function renderChart(bars) {
        const values = bars.map((b) => Number(b.value) || 0);
        const peak = Math.max(0, ...values) || 1;
        const magnitude = 10 ** Math.floor(Math.log10(peak));
        const top = magnitude * [1, 2, 2.5, 5, 10].find((step) => step * magnitude >= peak);
        const slot = 100 / Math.max(values.length, 1);
        const gap = Math.min(2.5, slot * 0.25);
        const caption = 'Completed sales per day, last 7 days';
        const svgNS = 'http://www.w3.org/2000/svg';
        const make = (tag, attrs = {}, text = null) => {
            const node = document.createElementNS(svgNS, tag);
            Object.entries(attrs).forEach(([k, v]) => node.setAttribute(k, String(v)));
            if (text !== null) node.textContent = text;
            return node;
        };
        const html = (tag, className, text) => {
            const node = document.createElement(tag);
            if (className) node.className = className;
            if (text !== undefined) node.textContent = text;
            return node;
        };

        const figure = html('figure', 'ub-chart ub-chart--md');
        figure.append(html('figcaption', 'ub-visually-hidden', caption));
        const plot = html('div', 'ub-chart__plot');
        plot.setAttribute('aria-hidden', 'true');
        const svg = make('svg', { class: 'ub-chart__svg', viewBox: '0 0 100 100', preserveAspectRatio: 'none', focusable: 'false' });
        [[0.5, 'ub-chart__grid'], [50, 'ub-chart__grid'], [99.5, 'ub-chart__base']].forEach(([y, cls]) => {
            svg.append(make('line', { class: cls, x1: 0, x2: 100, y1: y, y2: y, 'vector-effect': 'non-scaling-stroke' }));
        });
        bars.forEach((bar, i) => {
            const h = (values[i] / top) * 100;
            const rect = make('rect', {
                class: 'ub-chart__bar', x: (i * slot + gap / 2).toFixed(3), y: (100 - h).toFixed(3), width: (slot - gap).toFixed(3), height: h.toFixed(3),
            });
            rect.append(make('title', {}, `${dateText(bar.date)}: ${money(bar.value)}`));
            svg.append(rect);
        });
        plot.append(html('span', 'ub-chart__axis ub-chart__axis--max ub-num', compact(top)),
            html('span', 'ub-chart__axis ub-chart__axis--mid ub-num', compact(top / 2)), svg,
            html('span', 'ub-chart__axis ub-chart__axis--zero ub-num', '0'));
        const labels = html('ol', 'ub-chart__labels');
        labels.setAttribute('aria-hidden', 'true');
        bars.forEach((bar) => labels.append(html('li', '', bar.label)));
        const table = html('table', 'ub-visually-hidden');
        table.append(html('caption', '', caption));
        const tbody = html('tbody');
        bars.forEach((bar) => {
            const row = html('tr');
            const th = html('th', '', dateText(bar.date));
            th.scope = 'row';
            row.append(th, html('td', '', money(bar.value)));
            tbody.append(row);
        });
        table.append(tbody);
        figure.append(plot, labels, table);
        el.chart.replaceChildren(figure);
        el.chart.dataset.values = bars.map((b) => b.value).join(',');
    }

    function renderCash(session) {
        el.cashText.textContent = session
            ? `Open since ${hhmm(session.opened_at)} (${dateText(session.opened_at)}).`
            : 'No cash session is open. Cash payments need an open session.';
        el.cashText.dataset.open = session ? '1' : '0';
        if (el.cashOpen) el.cashOpen.hidden = !!session;
    }

    function renderTabs(tables) {
        if (!tables) { el.tabs.textContent = '–'; el.tabsNote.textContent = 'Open tabs could not be loaded.'; return; }
        const open = (tables.data || []).filter((t) => t.session_id);
        const due = open.reduce((sum, t) => sum + Math.max(0, cents(t.sale_total || 0) - cents(t.sale_paid || 0)), 0);
        el.tabs.textContent = number(open.length);
        el.tabsNote.textContent = open.length ? `${money(due / 100)} due on ${open.length === 1 ? 'this tab' : 'these tabs'}` : 'No open tabs. Every table is free.';
    }

    function renderRecent(rows) {
        el.recent.replaceChildren(...rows.map((sale) => {
            const row = fromTemplate('dash-recent-row');
            fill(row, {
                receipt: sale.receipt_no, time: `${dateText(sale.sale_date)}, ${hhmm(sale.sale_date)}`,
                credit: cents(sale.credit_amount) > 0 ? money(sale.credit_amount) : '–',
                customer: cents(sale.credit_amount) > 0 && sale.customer !== 'Walk-in' ? sale.customer : '', total: money(sale.total_amount),
            });
            row.querySelector('[data-field="receipt"]').href = `/sales/${sale.id}`;
            const [variant, label] = sale.status === 'completed' && cents(sale.credit_amount) > 0 ? ['warning', 'On credit'] : (STATUS[sale.status] || ['neutral', sale.status]);
            const badge = document.createElement('span');
            badge.className = `ub-badge ub-badge--${variant}`;
            badge.textContent = label;
            row.querySelector('[data-slot="status"]').append(badge);
            return row;
        }));
        el.recentEmpty.hidden = rows.length > 0;
    }

    function listItem(name, sub, value) {
        return fill(fromTemplate('dash-list-item'), { name, sub, value });
    }

    function renderLow(low) {
        el.low.replaceChildren(...low.items.map((p) => {
            const item = listItem(p.name, `minimum ${number(p.min_stock)} ${p.base_unit}`, `${number(p.qty)} ${p.base_unit}`);
            if (Number(p.qty) <= 0) item.classList.add('ub-dash__item--out');
            return item;
        }));
        el.lowEmpty.hidden = low.items.length > 0;
        el.lowCount.className = `ub-badge ub-badge--${low.count ? 'warning' : 'success'}`;
        el.lowCount.textContent = low.count ? `${number(low.count)} low` : 'None low';
        if (low.count > low.items.length) {
            el.low.append(listItem(`and ${number(low.count - low.items.length)} more`, 'with the inventory pages (F4)', ''));
        }
    }

    function renderStock(stock, categories) {
        page.querySelectorAll('[data-dash-stock]').forEach((dd) => {
            const key = dd.dataset.dashStock;
            dd.textContent = key === 'value' ? money(stock.value) : number(stock[key]);
        });
        el.categories.replaceChildren(...categories.map((c) => listItem(c.name, '', `${number(c.total)} ${Number(c.total) === 1 ? 'product' : 'products'}`)));
        el.categoriesEmpty.hidden = categories.length > 0;
    }

    function renderUpdated() {
        if (!state.updatedAt) return;
        const time = state.updatedAt.toTimeString().slice(0, 5);
        el.updated.textContent = `Updated at ${time}`;
        if (el.offlineTime) el.offlineTime.textContent = time;
    }

    function renderConnection() {
        el.offline.hidden = navigator.onLine || !state.loaded;
        qa('[data-dash-refresh]').forEach((button) => { button.disabled = !navigator.onLine; });
    }

    function schedule() {
        clearInterval(state.timer);
        state.timer = setInterval(() => { if (document.visibilityState === 'visible') load(); }, REFRESH_MS);
    }

    // D-085: chosen dates (one day or a range). The server checks them again.
    const custom = q('[data-dash-custom]');
    const customErrorText = q('[data-dash-custom-error]');
    function customError(message) {
        if (!customErrorText) return;
        customErrorText.textContent = message || '';
        customErrorText.hidden = !message;
    }
    function today() {
        const now = new Date();
        return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
    }
    if (custom) {
        custom.elements.from.max = today();
        custom.elements.to.max = today();
        custom.elements.from.value = state.from;
        custom.elements.to.value = state.to;
        custom.hidden = state.period !== 'custom';
        el.periods?.querySelectorAll('[data-period]').forEach((chip) => chip.setAttribute('aria-pressed', String(chip.dataset.period === state.period)));
        custom.elements.from.addEventListener('change', () => { custom.elements.to.min = custom.elements.from.value; });
        custom.addEventListener('submit', (event) => {
            event.preventDefault();
            const from = custom.elements.from.value;
            const to = custom.elements.to.value || from;
            if (!from) { customError('Choose the first day.'); custom.elements.from.focus(); return; }
            if (to < from) { customError('The end date must be on or after the start date.'); custom.elements.to.focus(); return; }
            customError('');
            state.period = 'custom';
            state.from = from;
            state.to = to;
            const url = new URL(window.location.href);
            url.searchParams.set('period', 'custom');
            url.searchParams.set('from', from);
            url.searchParams.set('to', to);
            window.history.replaceState(null, '', url);
            load();
            schedule();
        });
    }

    el.periods?.addEventListener('click', (event) => {
        const chip = event.target.closest('[data-period]');
        if (!chip) return;
        if (chip.dataset.period === 'custom') {
            // Shows the date fields; the figures change once "Show" is pressed.
            custom.hidden = false;
            el.periods.querySelectorAll('[data-period]').forEach((c) => c.setAttribute('aria-pressed', String(c === chip)));
            custom.elements.from.focus();
            return;
        }
        if (chip.dataset.period === state.period) return;
        if (custom) { custom.hidden = true; customError(''); }
        const url0 = new URL(window.location.href);
        url0.searchParams.delete('from');
        url0.searchParams.delete('to');
        window.history.replaceState(null, '', url0);
        state.period = chip.dataset.period;
        el.periods.querySelectorAll('[data-period]').forEach((c) => c.setAttribute('aria-pressed', String(c === chip)));
        const url = new URL(window.location.href);
        if (state.period === 'today') url.searchParams.delete('period'); else url.searchParams.set('period', state.period);
        window.history.replaceState(null, '', url);
        load();
        schedule();
    });
    qa('[data-dash-refresh]').forEach((button) => button.addEventListener('click', () => { load(); schedule(); }));
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible' && state.loaded) load(); });
    window.addEventListener('online', () => { renderConnection(); load(); });
    window.addEventListener('offline', renderConnection);

    // Opening a cash session (cash.operate): suggest the last closing amount, as the POS does.
    el.cashOpen?.addEventListener('click', async () => {
        if (el.opening.value !== '') return;
        try {
            const response = await api('cash/sessions/current');
            if (el.opening.value === '') el.opening.value = String(Number(response.suggested_opening || 0));
        } catch { /* the field stays empty; the person types the amount */ }
    });
    el.openForm?.addEventListener('ub:api-success', () => {
        el.dialog.close();
        toast('Cash session opened.', { variant: 'success' });
        load();
    });

    renderConnection();
    load();
    schedule();
}

const root = document.querySelector('[data-ub-dashboard]');
if (root) initDashboard(root);
