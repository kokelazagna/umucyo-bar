// F5 reports (D-093/D-094) over the accepted B9 API: the library search, one report (period, summary,
// chart, paged table with the server's totals, notes, Excel/CSV) and the print view. Every figure is
// shown as GET reports/{slug} sends it; the page computes no total. Totals and summary cover all rows
// of the period, not only the page on screen.
import { api } from '../api';
import { toast } from '../ui/toast';
import { money, number, dateText } from '../lib/format';
import { fromTemplate, fill } from '../lib/dom';
import { createListPage } from '../lib/list-page';
import { renderBarChart, renderShares } from '../lib/bar-chart';
import { presetRange, markPreset } from '../lib/periods';

export const PRINT_MAX = 5000; // D-094: rows printed at most; beyond that CSV is suggested
const PRINT_PAGE = 500; // ReportRunner::MAX_PER_PAGE
const NUMERIC = new Set(['money', 'int', 'pct']);
const TOP_N = 10;
// "Top" charts: the API value drawn and the row's name.
const TOP = {
    product_sales: { field: 'revenue', name: 'product' },
    stock_balance: { field: 'value', name: 'product' },
    customer_debt: { field: 'debt', name: 'customer' },
    supplier_balance: { field: 'balance', name: 'supplier' },
};

const library = document.querySelector('[data-ub-reports]');
if (library) initLibrary(library);
const report = document.querySelector('[data-ub-report]');
if (report) initReport(report);
const printView = document.querySelector('[data-ub-report-print]');
if (printView) initPrint(printView);

/** One value by its column (or summary) type, as text. */
export function cellText(value, type) {
    if (value === null || value === undefined || value === '') return '';
    if (value === 'TOTAL') return 'Total';
    switch (type) {
        case 'money': return money(value);
        case 'int': return number(value);
        case 'pct': return `${(Number(value) || 0).toFixed(1)}%`;
        case 'date': return dateText(value) || String(value);
        default: return String(value);
    }
}

function element(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
}

function headCells(columns) {
    return columns.map((c) => {
        const th = element('th', NUMERIC.has(c.type) ? 'ub-num' : '', c.label);
        th.scope = 'col';
        return th;
    });
}

function rowCells(row, columns) {
    return columns.map((c) => element('td', NUMERIC.has(c.type) ? 'ub-num ub-nowrap' : (c.type === 'date' ? 'ub-num ub-nowrap' : ''), cellText(row[c.key], c.type)));
}

function totalsCells(totals, columns) {
    return columns.map((c, i) => {
        const cell = element(i === 0 ? 'th' : 'td', NUMERIC.has(c.type) ? 'ub-num ub-nowrap' : '', cellText(totals[c.key], c.type));
        if (i === 0) cell.scope = 'row';
        return cell;
    });
}

function renderNotes(box, notes) {
    box.replaceChildren(...(notes || []).map((n) => element('p', 'ub-muted', n)));
    box.hidden = !(notes || []).length;
}

function periodWords(r) {
    if (r.kind === 'snapshot') return `As of ${dateText(r.to) || r.to}`;
    return r.from === r.to ? dateText(r.from) : `${dateText(r.from)} – ${dateText(r.to)}`;
}

// ---------------------------------------------------------------------------------------------- library

function initLibrary(root) {
    const input = root.querySelector('[data-report-search]');
    const count = root.querySelector('[data-report-count]');
    const none = root.querySelector('[data-report-none]');
    const fold = (text) => String(text).toLocaleLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
    input.addEventListener('input', () => {
        const words = fold(input.value).split(/\s+/).filter(Boolean);
        let shown = 0;
        root.querySelectorAll('[data-report-group]').forEach((group) => {
            let inGroup = 0;
            group.querySelectorAll('[data-report-item]').forEach((item) => {
                const hit = words.every((w) => fold(item.dataset.search).includes(w));
                item.hidden = !hit;
                inGroup += hit ? 1 : 0;
            });
            group.hidden = inGroup === 0;
            shown += inGroup;
        });
        count.textContent = `${number(shown)} ${shown === 1 ? 'report' : 'reports'}`;
        none.hidden = shown > 0;
    });
}

// ---------------------------------------------------------------------------------------------- report

function initReport(root) {
    const slug = root.dataset.ubReport;
    const q = (selector) => root.querySelector(selector);
    const form = q('[data-list-form]');
    const head = q('[data-report-head]').closest('tr');
    const totalsRow = q('[data-report-totals]');
    const summary = q('[data-report-summary]');
    const periodText = q('[data-period-text]');
    const rowsText = q('[data-report-rows]');
    const notes = q('[data-report-notes]');
    const chartKind = root.dataset.chart;
    const chartCard = q('[data-report-chart-card]');
    const printLink = document.querySelector('[data-report-print-link]');
    const presets = [...root.querySelectorAll('[data-preset]')];
    let columns = [];
    let chartPeriod = null;

    function period() {
        if (!form) return {};
        const from = form.elements.from.value;
        const to = form.elements.to.value;
        return { ...(from ? { from } : {}), ...(to ? { to } : {}) };
    }

    function syncLinks() {
        const url = new URL(printLink.href);
        url.search = new URLSearchParams({ ...period(), print: '1' }).toString();
        printLink.href = url.toString();
    }

    function renderSummary(items) {
        summary.replaceChildren(...(items || []).map(([label, value, type]) => {
            const card = fromTemplate('report-figure');
            fill(card, { label, value: cellText(value, type) });
            const loss = type === 'money' && /profit/i.test(label) && Number(value) < 0;
            card.classList.toggle('ub-report-figure--loss', loss);
            const sign = card.querySelector('[data-field="sign"]');
            sign.hidden = !loss;
            sign.textContent = loss ? 'Loss' : '';
            return card;
        }));
        summary.hidden = !(items || []).length;
        summary.setAttribute('aria-busy', 'false');
    }

    async function renderChart(response) {
        if (!chartCard) return;
        const box = q('[data-report-chart]');
        const note = q('[data-report-chart-note]');
        const caption = chartCard.querySelector('.ub-card__title')?.textContent || 'Chart';
        const say = (text) => { note.textContent = text || ''; note.hidden = !text; };
        say('');
        // Charts from the summary: payments by method (daily sales), expenses by category.
        if (chartKind === 'methods' || chartKind === 'categories') {
            const items = chartKind === 'methods'
                ? (response.summary || []).filter(([label]) => /^Collected/.test(label))
                    .map(([label, value]) => ({ label: label.replace(/^Collected (in|by) /, '').replace(/^./, (c) => c.toUpperCase()), name: label, value }))
                : (response.summary || []).slice(1).map(([label, value]) => ({ label, name: label, value }));
            chartCard.hidden = !items.some((b) => Number(b.value) > 0);
            if (chartCard.hidden) return;
            // Shares of a whole: a donut (at most five slices), otherwise bars of the largest.
            renderShares(box, items, { caption, valueText: money });
            return;
        }
        // Charts over the rows: all rows of the period in one request (at most 500), loaded again only
        // when the period changes, not when the table changes page.
        const key = `${response.from}|${response.to}`;
        if (key === chartPeriod) return;
        chartPeriod = key;
        let data;
        try {
            data = await api(`reports/${slug}`, { query: { from: response.from, to: response.to, per_page: PRINT_PAGE } });
        } catch {
            chartCard.hidden = true;
            return;
        }
        const rows = data.rows || [];
        const all = data.meta?.total_rows || rows.length;
        if (chartKind === 'top') {
            // The largest rows by one API value, at most TOP_N; the table lists every row.
            const { field, name } = TOP[slug];
            const top = rows.filter((r) => Number(r[field]) > 0).sort((a, b) => Number(b[field]) - Number(a[field])).slice(0, TOP_N);
            chartCard.hidden = top.length === 0;
            if (!top.length) return;
            renderBarChart(box, top.map((r) => ({ label: String(r[name]), name: String(r[name]), value: r[field] })), { caption, valueText: money, minSlots: 6 });
            if (all > rows.length) say(`From the first ${number(rows.length)} of ${number(all)} rows.`);
            return;
        }
        // Revenue per week or month, gross profit per day.
        const field = chartKind === 'profit' ? 'gp' : 'revenue';
        const name = chartKind === 'profit' ? 'date' : 'period';
        chartCard.hidden = rows.length === 0;
        if (!rows.length) return;
        if (rows.some((r) => Number(r[field]) < 0)) {
            // A loss cannot be drawn on a scale that starts at zero; the table lists every day.
            box.replaceChildren();
            say('No chart for this period: at least one day shows a loss. The table lists every day.');
            return;
        }
        const label = (r) => (name === 'date' ? dateText(r.date).slice(0, 6) : String(r.period));
        renderBarChart(box, rows.map((r) => ({ label: label(r), name: name === 'date' ? dateText(r.date) : String(r.period), value: r[field] })),
            { caption, valueText: money, minSlots: 6 });
        if (all > rows.length) say(`The chart shows the first ${number(rows.length)} of ${number(all)} rows.`);
    }

    const list = createListPage({
        root, endpoint: `reports/${slug}`, noun: ['row', 'rows'],
        // The columns come with each answer; rows() runs before any row is drawn, so the header is set here.
        rows: (r) => {
            columns = r.columns || [];
            head.replaceChildren(...headCells(columns));
            return r.rows || [];
        },
        meta: (r) => ({ current_page: r.meta.page, per_page: r.meta.per_page, total: r.meta.total_rows }),
        render: (row) => {
            const tr = document.createElement('tr');
            tr.append(...rowCells(row, columns));
            return tr;
        },
        onLoaded: (r) => {
            if (form) {
                form.elements.from.value = r.from;
                form.elements.to.value = r.to;
                markPreset(presets, r.from, r.to, (chip) => presetRange(chip.dataset.preset));
            }
            periodText.textContent = periodWords(r);
            rowsText.textContent = r.meta.total_rows
                ? `Totals and summary cover all ${number(r.meta.total_rows)} ${r.meta.total_rows === 1 ? 'row' : 'rows'}${r.kind === 'range' ? ' of the period' : ''}.`
                : '';
            renderSummary(r.summary);
            if (r.totals) totalsRow.replaceChildren(...totalsCells(r.totals, columns));
            totalsRow.hidden = !r.totals;
            renderNotes(notes, r.notes);
            syncLinks();
            renderChart(r);
        },
        onError: () => {
            periodText.textContent = 'The report could not be loaded.';
            summary.replaceChildren();
            summary.setAttribute('aria-busy', 'false');
            totalsRow.hidden = true;
        },
    });

    presets.forEach((button) => button.addEventListener('click', () => {
        const range = presetRange(button.dataset.preset);
        form.elements.from.value = range[0];
        form.elements.to.value = range[1];
        form.elements.to.dispatchEvent(new Event('change'));
    }));

    document.querySelectorAll('[data-report-export]').forEach((button) => {
        button.addEventListener('click', () => download(slug, button, period()));
    });

    list.load();
}

/** Excel or CSV with the session: a refusal (too many rows for Excel, no permission) is a message. */
async function download(slug, button, period) {
    const format = button.dataset.reportExport;
    const url = new URL(`/api/v1/reports/${slug}/export`, window.location.origin);
    Object.entries({ format, ...period }).forEach(([k, v]) => url.searchParams.set(k, v));
    button.disabled = true;
    button.setAttribute('aria-busy', 'true');
    try {
        const response = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        if (!response.ok) {
            const data = await response.json().catch(() => null);
            if (response.status === 401 || response.status === 419) {
                document.dispatchEvent(new CustomEvent('ub:session-expired'));
                return;
            }
            toast(data?.errors?.format?.[0] || data?.message || 'The file could not be prepared. Try again in a moment.', { variant: 'danger', title: 'Download refused' });
            return;
        }
        const blob = await response.blob();
        const name = (response.headers.get('Content-Disposition') || '').match(/filename="?([^";]+)"?/)?.[1] || `${slug}.${format}`;
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = name;
        document.body.append(link);
        link.click();
        link.remove();
        setTimeout(() => URL.revokeObjectURL(link.href), 1000);
        toast(`${name} downloaded.`, { variant: 'success' });
    } catch {
        toast('You appear to be offline. Check the connection and try again.', { variant: 'danger', title: 'Download failed' });
    } finally {
        button.disabled = false;
        button.removeAttribute('aria-busy');
    }
}

// ---------------------------------------------------------------------------------------------- print

function initPrint(root) {
    const slug = root.dataset.ubReportPrint;
    const q = (selector) => root.querySelector(selector);
    const params = new URLSearchParams(window.location.search);
    const period = Object.fromEntries(['from', 'to'].filter((k) => params.get(k)).map((k) => [k, params.get(k)]));
    const printNow = q('[data-print-now]');
    const back = q('[data-print-back]');
    let printOnce = params.get('print') === '1';
    back.href = `${back.getAttribute('href')}${Object.keys(period).length ? `?${new URLSearchParams(period)}` : ''}`;
    printNow.addEventListener('click', () => window.print());

    (async () => {
        try {
            const first = await api(`reports/${slug}`, { query: { ...period, page: 1, per_page: PRINT_PAGE } });
            const total = first.meta.total_rows;
            if (total > PRINT_MAX) {
                const box = q('[data-print-too-many]');
                box.textContent = `This report has ${number(total)} rows; printing is limited to ${number(PRINT_MAX)}. Download CSV from the report page, or choose a shorter period.`;
                box.hidden = false;
                return;
            }
            const rows = [...(first.rows || [])];
            for (let page = 2; rows.length < total; page += 1) {
                const next = await api(`reports/${slug}`, { query: { from: first.from, to: first.to, page, per_page: PRINT_PAGE } });
                if (!(next.rows || []).length) break;
                rows.push(...next.rows);
            }
            const columns = first.columns || [];
            q('[data-print-head]').replaceChildren(...headCells(columns));
            q('[data-print-rows-body]').replaceChildren(...rows.map((row) => {
                const tr = document.createElement('tr');
                tr.append(...rowCells(row, columns));
                return tr;
            }));
            const totals = q('[data-print-totals]');
            if (first.totals) totals.replaceChildren(...totalsCells(first.totals, columns));
            totals.hidden = !first.totals;
            q('[data-print-period]').textContent = periodWords(first);
            q('[data-print-rows]').textContent = number(total);
            q('[data-print-summary]').replaceChildren(...(first.summary || []).map(([label, value, type]) => {
                const div = element('div');
                div.append(element('dt', '', label), element('dd', '', cellText(value, type)));
                return div;
            }));
            renderNotes(q('[data-print-notes]'), first.notes);
            q('[data-print-body]').hidden = false;
            printNow.disabled = false;
            if (printOnce) {
                printOnce = false;
                const url = new URL(window.location.href);
                url.searchParams.delete('print');
                window.history.replaceState(null, '', url);
                window.print();
            }
        } catch (e) {
            if (!e?.isSessionExpired) q('[data-print-error]').hidden = false;
        } finally {
            q('[data-print-loading]').hidden = true;
        }
    })();
}
