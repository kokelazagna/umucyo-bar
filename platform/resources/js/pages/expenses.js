// F4c expenses (D-078/D-079) over the accepted B6 API: the list with category and date filters and the
// server's page total, and the new-expense dialog. A cash expense comes out of the open cash session.
import { api } from '../api';
import { toast } from '../ui/toast';
import { money, dateText, todayKigali, METHOD_LABELS } from '../lib/format';
import { fromTemplate, fill } from '../lib/dom';
import { createListPage } from '../lib/list-page';
import { bindActionForm, resetActionForm, amountValue } from '../lib/action-form';
import { cashDrawer, amountNumber, renderCashNote, cashRefusal } from '../lib/cash-drawer';

const root = document.querySelector('[data-ub-expenses]');
if (root) initExpenses(root);

function option(value, label) {
    const node = document.createElement('option');
    node.value = value;
    node.textContent = label;
    return node;
}

function initExpenses(page) {
    const q = (selector) => document.querySelector(selector);
    const filter = q('[data-expense-categories]');
    const form = q('[data-expense-form]');
    const select = q('[data-expense-category-select]');
    const other = q('[data-expense-other]');
    const note = form.querySelector('[data-cash-note]');
    const total = q('[data-expenses-total]');
    const canCash = page.dataset.canCash === '1';
    let drawer;

    const list = createListPage({
        root: page, endpoint: 'expenses', noun: ['expense', 'expenses'],
        render: (e) => {
            const node = fromTemplate('expense-row');
            fill(node, {
                date: dateText(e.expense_date), description: e.description,
                sub: [e.expense_code, e.category_name].filter(Boolean).join(' · '),
                category: e.category_name || '–', method: METHOD_LABELS[e.payment_method] || e.payment_method,
                by: e.recorded_name || '–', amount: money(e.amount),
            });
            return node;
        },
        onLoaded: (response) => {
            total.hidden = !(response.data || []).length;
            q('[data-expenses-total-value]').textContent = money(response.page_total);
        },
    });

    function updateNote() {
        renderCashNote(note, drawer, form.elements.payment_method.value, amountNumber(form.elements.amount), 'out');
    }
    async function refreshDrawer() {
        drawer = await cashDrawer(canCash);
        updateNote();
    }

    // Categories: the filter and the dialog share one request; "Other" types a new name, which the server
    // adds with the expense, so the lists are loaded again after such a save.
    async function loadCategories() {
        const keep = filter.value || new URLSearchParams(window.location.search).get('category') || '';
        let rows = [];
        try { rows = (await api('expense-categories')).data || []; } catch { /* the dialog still offers "Other" */ }
        filter.replaceChildren(option('', 'All categories'), ...rows.map((c) => option(String(c.id), c.name)));
        select.replaceChildren(option('', 'Choose a category'), ...rows.map((c) => option(String(c.id), c.name)), option('__other__', 'Other (type a name)'));
        filter.value = keep;
    }
    loadCategories().finally(() => list.load());

    select.addEventListener('change', () => {
        other.hidden = select.value !== '__other__';
        if (!other.hidden) form.elements.category_other.focus();
    });
    form.elements.payment_method.addEventListener('change', updateNote);
    form.elements.amount.addEventListener('input', updateNote);

    bindActionForm(form, {
        path: () => 'expenses',
        payload: (f) => ({
            category_id: f.elements.category_id.value, category_other: f.elements.category_other.value.trim(),
            description: f.elements.description.value.trim(), amount: amountValue(f.elements.amount),
            payment_method: f.elements.payment_method.value, expense_date: f.elements.expense_date.value,
        }),
        explain: (errors) => {
            const refusal = cashRefusal(errors, amountNumber(form.elements.amount), 'out');
            if (refusal) refreshDrawer();
            return refusal;
        },
        onSuccess: (response) => {
            toast(`Expense recorded: ${money(response.data.amount)}.`, { variant: 'success' });
            if (select.value === '__other__') loadCategories();
            list.load();
        },
        onLost: () => list.load(),
        lostText: 'The answer was lost. The list has been reloaded: check it before recording the expense again, so it is not recorded twice.',
    });

    // Opening the dialog starts it clean: today's date, cash, and the drawer as it is now.
    q('[data-expense-new]').addEventListener('click', () => {
        resetActionForm(form);
        other.hidden = true;
        form.elements.expense_date.value = todayKigali();
        form.elements.expense_date.max = todayKigali();
        form.elements.payment_method.value = 'cash';
        note.textContent = '';
        refreshDrawer();
    });
}
