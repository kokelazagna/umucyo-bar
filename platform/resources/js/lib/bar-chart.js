// Bar chart for a short series, the same markup, scale and accessible table as x-ui.chart-bar (F0):
// bars start at zero, a "nice" top of scale, exact values in each bar's <title> and in a visually hidden
// table. Shared by the dashboard (F3) and the reports (F5). Values are drawn as the server sent them.
import { compact } from './format';

const svgNS = 'http://www.w3.org/2000/svg';

function make(tag, attrs = {}, text = null) {
    const node = document.createElementNS(svgNS, tag);
    Object.entries(attrs).forEach(([k, v]) => node.setAttribute(k, String(v)));
    if (text !== null) node.textContent = text;
    return node;
}

function html(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
}

/**
 * @param {Element} container replaced by the chart
 * @param {{ label: string, name: string, value: number|string }[]} bars label under the axis, name for the
 *        tooltip and the hidden table
 * @param {{ caption: string, valueText: (value: number|string) => string, maxLabels?: number, minSlots?: number,
 *          colored?: boolean, legend?: boolean, barRatio?: number }} options
 *        maxLabels: above this many bars only every n-th axis label is written (all stay in the table);
 *        minSlots: a short series keeps a normal bar width (the remaining slots stay empty on the right);
 *        colored: each bar its own chart colour (at most 5 bars); legend: name and value of each bar as text
 *        under the chart; barRatio: column width as a share of its slot (narrow columns), centred
 */
export function renderBarChart(container, bars, {
    caption, valueText, maxLabels = 14, minSlots = 1, colored = false, legend = false, barRatio = null,
}) {
    const values = bars.map((b) => Number(b.value) || 0);
    const peak = Math.max(0, ...values) || 1;
    const magnitude = 10 ** Math.floor(Math.log10(peak));
    const top = magnitude * [1, 2, 2.5, 5, 10].find((step) => step * magnitude >= peak);
    const slot = 100 / Math.max(values.length, minSlots, 1);
    const gap = Math.min(2.5, slot * 0.25);
    const every = Math.max(1, Math.ceil(bars.length / maxLabels));

    const figure = html('figure', 'ub-chart ub-chart--md');
    figure.append(html('figcaption', 'ub-visually-hidden', caption));
    const plot = html('div', 'ub-chart__plot');
    plot.setAttribute('aria-hidden', 'true');
    const svg = make('svg', { class: 'ub-chart__svg', viewBox: '0 0 100 100', preserveAspectRatio: 'none', focusable: 'false' });
    [[0.5, 'ub-chart__grid'], [50, 'ub-chart__grid'], [99.5, 'ub-chart__base']].forEach(([y, cls]) => {
        svg.append(make('line', { class: cls, x1: 0, x2: 100, y1: y, y2: y, 'vector-effect': 'non-scaling-stroke' }));
    });
    bars.forEach((bar, i) => {
        const h = (Math.max(0, values[i]) / top) * 100;
        const width = barRatio ? Math.min(slot - gap, slot * barRatio) : slot - gap;
        const rect = make('rect', {
            class: colored ? `ub-chart__bar ub-chart__bar--${(i % 5) + 1}` : 'ub-chart__bar',
            x: (i * slot + (slot - width) / 2).toFixed(3), y: (100 - h).toFixed(3), width: width.toFixed(3), height: h.toFixed(3),
        });
        rect.append(make('title', {}, `${bar.name}: ${valueText(bar.value)}`));
        svg.append(rect);
    });
    plot.append(html('span', 'ub-chart__axis ub-chart__axis--max ub-num', compact(top)),
        html('span', 'ub-chart__axis ub-chart__axis--mid ub-num', compact(top / 2)), svg,
        html('span', 'ub-chart__axis ub-chart__axis--zero ub-num', '0'));
    const labels = html('ol', 'ub-chart__labels');
    labels.setAttribute('aria-hidden', 'true');
    bars.forEach((bar, i) => labels.append(html('li', '', i % every === 0 ? bar.label : '')));
    for (let i = bars.length; i < minSlots; i += 1) labels.append(html('li'));
    const table = html('table', 'ub-visually-hidden');
    table.append(html('caption', '', caption));
    const tbody = html('tbody');
    bars.forEach((bar) => {
        const row = html('tr');
        const th = html('th', '', bar.name);
        th.scope = 'row';
        row.append(th, html('td', '', valueText(bar.value)));
        tbody.append(row);
    });
    table.append(tbody);
    figure.append(plot, labels);
    if (legend) {
        const list = html('ul', 'ub-chart__legend');
        bars.forEach((bar, i) => {
            const row = html('li', 'ub-donut__item');
            row.append(html('span', `ub-donut__swatch ub-donut__swatch--${colored ? (i % 5) + 1 : 1}`), html('span', 'ub-donut__label', bar.name),
                html('span', 'ub-donut__value ub-num', valueText(bar.value)));
            list.append(row);
        });
        figure.append(list); // the legend is the readable text, so the hidden table is not needed
    } else {
        figure.append(table);
    }
    container.replaceChildren(figure);
    return figure;
}

export const DONUT_MAX = 5; // one chart colour per slice (--ub-chart-1 … --ub-chart-5)

/**
 * Donut for the shares of a whole (payments by method, expenses by category). Arc sizes are geometry
 * from the values the server sent; the legend prints every name and value as text, so the colour is
 * never the only way to read it. At most DONUT_MAX items with a value above zero.
 * @param {Element} container replaced by the chart
 * @param {{ label: string, value: number|string }[]} items
 * @param {{ caption: string, valueText: (value: number|string) => string, center?: string }} options
 */
export function renderDonut(container, items, { caption, valueText, center = '' }) {
    const slices = items.filter((i) => Number(i.value) > 0).slice(0, DONUT_MAX);
    const whole = slices.reduce((sum, i) => sum + Number(i.value), 0) || 1;
    const figure = html('figure', 'ub-donut');
    figure.append(html('figcaption', 'ub-visually-hidden', caption));
    // r = 15.915 gives a circumference of 100, so each arc length is its share in percent.
    const svg = make('svg', { class: 'ub-donut__svg', viewBox: '0 0 42 42', focusable: 'false', 'aria-hidden': 'true' });
    svg.append(make('circle', { class: 'ub-donut__track', cx: 21, cy: 21, r: 15.915 }));
    let start = 0;
    slices.forEach((item, i) => {
        const share = (Number(item.value) / whole) * 100;
        const gap = slices.length > 1 ? Math.min(0.8, share / 2) : 0;
        const arc = make('circle', {
            class: `ub-donut__slice ub-donut__slice--${i + 1}`, cx: 21, cy: 21, r: 15.915,
            'stroke-dasharray': `${(share - gap).toFixed(3)} ${(100 - share + gap).toFixed(3)}`,
            'stroke-dashoffset': (25 - start).toFixed(3),
        });
        arc.append(make('title', {}, `${item.label}: ${valueText(item.value)}`));
        svg.append(arc);
        start += share;
    });
    const plot = html('div', 'ub-donut__plot');
    plot.append(svg);
    if (center) plot.append(html('span', 'ub-donut__center', center));
    const legend = html('ul', 'ub-donut__legend');
    slices.forEach((item, i) => {
        const row = html('li', 'ub-donut__item');
        row.append(html('span', `ub-donut__swatch ub-donut__swatch--${i + 1}`), html('span', 'ub-donut__label', item.label),
            html('span', 'ub-donut__value ub-num', valueText(item.value)));
        legend.append(row);
    });
    figure.append(plot, legend);
    container.replaceChildren(figure);
    return figure;
}

/**
 * Shares of a whole: a donut when at most DONUT_MAX items have a value, otherwise vertical bars of the
 * largest ten (the page never adds items up into an "Other" slice).
 */
export function renderShares(container, items, { caption, valueText, center = '' }) {
    const positive = items.filter((i) => Number(i.value) > 0).sort((a, b) => Number(b.value) - Number(a.value));
    if (positive.length <= DONUT_MAX) return renderDonut(container, positive, { caption, valueText, center });
    return renderBarChart(container, positive.slice(0, 10).map((i) => ({ label: i.label, name: i.label, value: i.value })),
        { caption, valueText, minSlots: 6 });
}
