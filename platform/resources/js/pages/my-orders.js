// D-102 My orders: the member's table orders over GET tables/my-orders (read only). Figures, statuses
// and values are shown as the server sent them; the page only formats them.
import { api } from '../api';
import { money, number, dateText, dateTimeText } from '../lib/format';
import { fromTemplate, fill } from '../lib/dom';
import { createListPage } from '../lib/list-page';
import { presetRange, markPreset } from '../lib/periods';

const STATUS = {
    preparing: ['warning', 'Being prepared'],
    sent: ['info', 'Sent'],
    tab_closed: ['success', 'Tab closed'],
    not_sent: ['neutral', 'Not sent'],
};

const root = document.querySelector('[data-ub-my-orders]');
if (root) init(root);

function init(root) {
    const q = (selector) => root.querySelector(selector);
    const form = q('[data-list-form]');
    const presets = [...root.querySelectorAll('[data-preset]')];
    const periodText = q('[data-period-text]');
    const rowsText = q('[data-orders-rows]');
    const summary = q('[data-orders-summary]');
    const waiterSelect = q('[data-orders-waiter]');
    const canPick = root.dataset.canPick === '1';
    let showWho = false;

    const figure = (key) => summary.querySelector(`[data-orders-figure="${key}"]`);
    const label = (key) => summary.querySelector(`[data-orders-label="${key}"]`);
    const hint = (key) => summary.querySelector(`[data-orders-hint="${key}"]`);

    function badge([variant, text]) {
        const span = document.createElement('span');
        span.className = `ub-badge ub-badge--${variant}`;
        span.textContent = text;
        return span;
    }

    function itemsText(order) {
        const lines = order.items.filter((i) => i.state !== 'void');
        return lines.length
            ? lines.map((i) => `${number(i.quantity)} × ${i.product_name} (${i.unit_name})`).join(', ')
            : '–';
    }

    const list = createListPage({
        root, endpoint: 'tables/my-orders', noun: ['order', 'orders'],
        render: (order) => {
            const node = fromTemplate('order-row');
            const voided = order.voided_lines;
            fill(node, {
                time: dateTimeText(order.created_at),
                table: `Table ${order.table_code}`,
                who: order.waiter_name || '–',
                items: itemsText(order),
                voided: voided ? `${number(voided)} ${voided === 1 ? 'line' : 'lines'} voided` : '',
                // A round still being taken has no billed value yet: show what it will be.
                value: order.status === 'preparing' ? `${money(order.draft_value)} (not sent)` : money(order.value),
            });
            node.querySelector('[data-field="voided"]').hidden = !voided;
            const link = node.querySelector('[data-field="table"]');
            if (order.status === 'preparing' || order.status === 'sent') link.href = `/tables/tabs/${order.tab_id}`;
            else link.removeAttribute('class');
            node.querySelector('[data-slot="status"]').append(badge(STATUS[order.status] || ['neutral', order.status]));
            const who = node.querySelector('[data-orders-who]');
            if (who) who.hidden = !showWho;
            return node;
        },
        onLoaded: (r) => {
            form.elements.from.value = r.period.from;
            form.elements.to.value = r.period.to;
            markPreset(presets, r.period.from, r.period.to, (chip) => presetRange(chip.dataset.preset));
            periodText.textContent = r.period.from === r.period.to
                ? dateText(r.period.from)
                : `${dateText(r.period.from)} – ${dateText(r.period.to)}`;
            const s = r.summary;
            figure('orders_sent').textContent = number(s.orders_sent);
            figure('preparing').textContent = number(s.preparing);
            figure('value_sent').textContent = money(s.value_sent);
            figure('paid_on_tabs').textContent = money(s.paid_on_tabs);
            const someoneElse = canPick && waiterSelect && waiterSelect.value !== '' && r.waiter_id !== 0;
            label('paid_on_tabs').textContent = r.waiter_id === 0 ? 'Paid on all tabs' : (someoneElse ? 'Paid on their tabs' : 'Paid on my tabs');
            const whose = r.waiter_id === 0 ? 'all' : (someoneElse ? 'their' : 'your');
            hint('value_sent').textContent = whose === 'your' ? 'Selling price of what you sent' : 'Selling price of what was sent';
            hint('paid_on_tabs').textContent = `Payments received on ${whose} tabs`;
            summary.setAttribute('aria-busy', 'false');
            showWho = r.waiter_id === 0;
            document.querySelector('[data-orders-who-head]')?.toggleAttribute('hidden', !showWho);
            root.querySelectorAll('[data-orders-who]').forEach((cell) => { cell.hidden = !showWho; });
            rowsText.textContent = r.meta.total
                ? `${number(r.meta.total)} ${r.meta.total === 1 ? 'order' : 'orders'} in the period.`
                : '';
        },
        onError: () => {
            periodText.textContent = 'Your orders could not be loaded.';
            summary.setAttribute('aria-busy', 'false');
        },
    });

    presets.forEach((button) => button.addEventListener('click', () => {
        const range = presetRange(button.dataset.preset);
        form.elements.from.value = range[0];
        form.elements.to.value = range[1];
        form.elements.to.dispatchEvent(new Event('change'));
    }));

    // A manager may look at one member's orders: the floor's staff list names them.
    if (waiterSelect) {
        api('tables').then((response) => {
            const chosen = new URLSearchParams(window.location.search).get('waiter_id') ?? '';
            waiterSelect.append(...(response.staff || []).map((s) => new Option(s.full_name, String(s.id))));
            waiterSelect.value = chosen;
        }).catch(() => {});
    }

    list.load();
}
