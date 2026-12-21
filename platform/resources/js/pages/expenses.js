// F4c expenses (D-078/D-079) over the accepted B6 API: the list with category and date filters and the
// server's page total, and the new-expense dialog. A cash expense comes out of the open cash session.
// F7b: without the connection a cash or Mobile Money expense is saved on this device and sent later.
import { api } from '../api';
import { toast } from '../ui/toast';
import { money, cents, dateText, todayKigali, METHOD_LABELS } from '../lib/format';
import { fromTemplate, fill, clientKey } from '../lib/dom';
import { isOnline, stillOnline, save, keep as keepHere, kept } from '../offline';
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
        try {
            rows = (await api('expense-categories', { timeout: 10000 })).data || [];
            keepHere('expense-categories', rows);
        } catch (error) { // the dialog still offers "Other"
            if (error.isNetwork) rows = (await kept('expense-categories')) || [];
        }
        filter.replaceChildren(option('', 'All categories'), ...rows.map((c) => option(String(c.id), c.name)));
        const chosen = select.value; // the lists also load again while someone fills the form (the connection is back, a saved action was sent)
        select.replaceChildren(option('', 'Choose a category'), ...rows.map((c) => option(String(c.id), c.name)), option('__other__', 'Other (type a name)'));
        filter.value = keep;
        select.value = [...select.options].some((o) => o.value === chosen) ? chosen : '';
    }
    loadCategories().finally(() => list.load());

    select.addEventListener('change', () => {
        other.hidden = select.value !== '__other__';
        if (!other.hidden) form.elements.category_other.focus();
    });
    form.elements.payment_method.addEventListener('change', updateNote);
    form.elements.amount.addEventListener('input', updateNote);

    const offline = q('[data-expense-offline]');
    const connection = () => { offline.hidden = isOnline(); };
    document.addEventListener('ub:offline-change', () => { connection(); if (isOnline()) loadCategories().finally(() => list.load()); });
    document.addEventListener('ub:offline-sent', () => { loadCategories().finally(() => list.load()); });
    connection();

    const expense = (f) => ({
        category_id: f.elements.category_id.value, category_other: f.elements.category_other.value.trim(),
        description: f.elements.description.value.trim(), amount: amountValue(f.elements.amount),
        payment_method: f.elements.payment_method.value, expense_date: f.elements.expense_date.value,
    });
    let lost = ''; // the expense whose answer was lost: it has no key online, so it is never saved here too

    /** Saves the expense on this device when the server cannot be reached; asked before anything is sent. */
    async function instead(f) {
        if (await stillOnline()) return false;
        const e = expense(f);
        if (JSON.stringify(e) === lost) throw new Error('The connection was lost while this expense was sent, so it may be recorded already. Check the list when the connection is back.');
        const named = e.category_id === '__other__';
        if (!e.category_id || (named && e.category_other.length < 2)) throw new Error(named ? 'Type the category name (2 to 80 characters).' : 'Choose a category.');
        if (e.description.length < 3) throw new Error('Describe the expense (3 to 255 characters).');
        if (!(cents(e.amount) > 0)) throw new Error('The amount must be greater than 0.');
        if (!e.expense_date || e.expense_date > todayKigali()) throw new Error('Choose today or an earlier date.');
        if (!['cash', 'mobile_money'].includes(e.payment_method)) throw new Error('Bank and card expenses need the connection. Choose cash or Mobile Money, or wait.');
        if (e.payment_method === 'cash' && canCash && (await kept('cash')) === null) throw new Error('No cash session was open when the connection was lost, so cash cannot be paid out. Choose Mobile Money, or wait.');
        const category = named ? e.category_other : select.selectedOptions[0].textContent;
        await save({
            type: 'expense_create', clientId: clientKey(), title: `Expense · ${money(e.amount)}`,
            summary: `${category}: ${e.description}. ${METHOD_LABELS[e.payment_method]}, ${dateText(e.expense_date)}`,
            payload: { ...(named ? { new_category: e.category_other } : { category_id: Number(e.category_id) }),
                description: e.description, amount: Number(e.amount), payment_method: e.payment_method, expense_date: e.expense_date },
        }).catch(() => { throw new Error('This expense could not be saved on this device. Write it down and record it when the connection is back.'); });
        toast(`Expense of ${money(e.amount)} saved on this device. It is sent when the connection is back.`, { variant: 'success' });
        return true;
    }

    bindActionForm(form, {
        instead,
        path: () => 'expenses',
        payload: expense,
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
        onLost: () => { lost = JSON.stringify(expense(form)); list.load(); },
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
