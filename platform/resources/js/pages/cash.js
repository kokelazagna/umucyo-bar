// F4c cash pages (D-078/D-079) over the accepted B6 API: the current session and the past sessions
// (/cash), one session with its movements (/cash/sessions/{id}), and the deposit, withdrawal and counted
// close dialogs. Every figure is the server's (CashLedger: expected = opening + in − out); the close
// difference shown before saving is a preview the server computes again.
import { api } from '../api';
import { toast } from '../ui/toast';
import { money, cents, dateTimeText } from '../lib/format';
import { fromTemplate, fill } from '../lib/dom';
import { createListPage, rowActions } from '../lib/list-page';
import { bindActionForm, resetActionForm, amountValue } from '../lib/action-form';
import { waitingItems, send } from '../offline';

const KINDS = {
    sale: 'Sale', debt_payment: 'Debt payment', deposit: 'Deposit',
    supplier_payment: 'Supplier payment', expense: 'Expense', owner_withdrawal: 'Withdrawal', refund: 'Refund',
};
const IN_KINDS = ['sale', 'debt_payment', 'deposit'];
const OUT_KINDS = ['supplier_payment', 'expense', 'owner_withdrawal', 'refund'];

function badge(variant, label) {
    const span = document.createElement('span');
    span.className = `ub-badge ub-badge--${variant}`;
    span.textContent = label;
    return span;
}

/** "Over by 500 RWF", "Short by 500 RWF" or "Matches": never colour alone. */
function varianceWords(value) {
    const c = cents(value);
    if (!Number.isFinite(c) || c === 0) return ['success', 'Matches', money(0)];
    return c > 0 ? ['warning', 'Over', `+${money(Math.abs(c) / 100)}`] : ['danger', 'Short', `−${money(Math.abs(c) / 100)}`];
}

/** Cash in and out by kind, from the summary (txn_type => total). Kinds with no movement are left out. */
function renderBreakdown(target, summary) {
    if (!target) return;
    const rows = [];
    [['in', IN_KINDS, '+'], ['out', OUT_KINDS, '−']].forEach(([direction, kinds, sign]) => {
        kinds.forEach((kind) => {
            const value = summary[kind];
            if (!value || cents(value) === 0) return;
            const wrap = document.createElement('div');
            wrap.className = `ub-cash-breakdown__row ub-cash-breakdown__row--${direction}`;
            const dt = document.createElement('dt');
            dt.textContent = KINDS[kind];
            const dd = document.createElement('dd');
            dd.className = 'ub-num';
            dd.textContent = `${sign} ${money(value)}`;
            wrap.append(dt, dd);
            rows.push(wrap);
        });
    });
    if (!rows.length) {
        const p = document.createElement('p');
        p.className = 'ub-muted';
        p.textContent = 'No cash has moved yet in this session.';
        rows.push(p);
    }
    target.replaceChildren(...rows);
}

function renderSums(root, summary, session) {
    const values = { opening: summary.opening, total_in: summary.total_in, total_out: summary.total_out, expected: summary.expected };
    if (session?.status === 'closed') {
        values.expected = session.expected_closing ?? summary.expected;
        values.counted = session.counted_closing;
        values.variance = session.variance;
    }
    Object.entries(values).forEach(([key, value]) => {
        const target = root.querySelector(`[data-cash-sum="${key}"]`);
        if (!target) return;
        if (key === 'variance') {
            const [, word, amount] = varianceWords(value);
            target.textContent = amount;
            const label = root.querySelector('[data-session-variance-label]');
            if (label) label.textContent = word === 'Matches' ? 'Difference' : `Difference (${word.toLowerCase()})`;
        } else {
            target.textContent = money(value);
        }
    });
}

// ------------------------------------------------------------------ dialogs (shared)
// `state.session` is the open session the dialogs act on, `state.expected` its expected cash (preview).
function initDialogs(state, reload) {
    const dialogs = document.querySelectorAll('[data-cash-action]');
    if (!dialogs.length) return;
    const lostText = 'The answer was lost. The session has been reloaded: check its movements before trying again, so nothing is recorded twice.';
    const done = {
        deposits: () => 'Cash added to the drawer.',
        withdrawals: () => 'Cash taken from the drawer.',
        close: (response) => {
            const [, word, amount] = varianceWords(response.variance);
            return word === 'Matches' ? 'Session closed. The count matches the expected cash.' : `Session closed. ${word} by ${amount.replace(/^[+−]/, '')}.`;
        },
    };

    dialogs.forEach((form) => {
        const action = form.dataset.cashAction;
        bindActionForm(form, {
            path: () => `cash/sessions/${state.session.id}/${action}`,
            payload: (f) => (action === 'close'
                ? { counted: amountValue(f.elements.counted), notes: f.elements.notes.value.trim() }
                : { amount: amountValue(f.elements.amount), description: f.elements.description.value.trim() }),
            check: (f) => {
                if (!state.session) return 'No cash session is open.';
                if (action === 'close' && amountValue(f.elements.counted) === '') return 'Enter the cash counted in the drawer.';
                return null;
            },
            explain: (errors) => (errors.session ? [].concat(errors.session)[0] : null),
            onSuccess: (response) => { toast(done[action](response), { variant: 'success' }); reload(); },
            onLost: reload,
            lostText,
        });
    });

    // The close preview: counted against the expected cash, in words, before saving.
    const close = document.querySelector('[data-cash-action="close"]');
    const check = (key) => close?.querySelector(`[data-cash-check="${key}"]`);
    function preview() {
        if (!close) return;
        const counted = cents(amountValue(close.elements.counted));
        const expected = cents(state.expected);
        check('expected').textContent = Number.isFinite(expected) ? money(state.expected) : '–';
        const box = close.querySelector('[data-cash-check]');
        box.classList.remove('ub-cash-check--over', 'ub-cash-check--short', 'ub-cash-check--match');
        if (amountValue(close.elements.counted) === '' || !Number.isFinite(counted)) {
            check('counted').textContent = '–';
            check('difference').textContent = '–';
            check('label').textContent = 'Difference';
            check('note').textContent = 'Enter the counted cash to compare it with the expected amount.';
            return;
        }
        const diff = counted - expected;
        check('counted').textContent = money(counted / 100);
        const [, word, amount] = varianceWords(diff / 100);
        check('difference').textContent = amount;
        check('label').textContent = word === 'Matches' ? 'Difference' : `Difference (${word.toLowerCase()})`;
        box.classList.add(word === 'Matches' ? 'ub-cash-check--match' : (diff > 0 ? 'ub-cash-check--over' : 'ub-cash-check--short'));
        check('note').textContent = word === 'Matches'
            ? 'The count matches the expected cash.'
            : `The drawer has ${amount.replace(/^[+−]/, '')} ${diff > 0 ? 'more' : 'less'} than expected. Add a note explaining the difference.`;
    }
    close?.elements.counted.addEventListener('input', preview);

    // F7b (D-132): cash taken or paid here that the server does not have yet makes the count look wrong.
    function warnWaiting() {
        const box = close?.querySelector('[data-cash-waiting]');
        if (!box) return;
        const items = waitingItems({ refused: true }).filter((i) => i.type !== 'table_order');
        const received = items.flatMap((i) => i.payload.payments || []).reduce((n, p) => n + (p.method === 'cash' ? cents(p.amount) : 0), 0);
        const spent = items.reduce((n, i) => n + (i.type === 'expense_create' && i.payload.payment_method === 'cash' ? cents(i.payload.amount) : 0), 0);
        const cash = [received ? `${money(received / 100)} of cash received` : '', spent ? `${money(spent / 100)} of cash paid out` : ''].filter(Boolean).join(' and ');
        const one = items.length === 1;
        box.hidden = !items.length;
        box.querySelector('[data-cash-waiting-text]').textContent = `${items.length} ${one ? 'action' : 'actions'} saved on this device ${one ? 'is' : 'are'} not in the records${cash ? `: ${cash}. The expected cash leaves it out, so the count will not match` : ''}. Close this window and use Review at the bottom of the page first. Other devices are not checked.`;
    }
    document.addEventListener('ub:offline-items', warnWaiting);

    // Opening a dialog starts it clean, with the latest expected cash.
    document.addEventListener('click', (event) => {
        const opener = event.target.closest('[data-cash-dialog]');
        if (!opener) return;
        const form = document.getElementById(opener.dataset.ubOpen)?.querySelector('form');
        if (!form) return;
        resetActionForm(form);
        if (form === close) { preview(); warnWaiting(); send(); }
        const note = form.querySelector('[data-cash-drawer-note]');
        if (note) note.textContent = `Expected in the drawer now: ${money(state.expected)}. A withdrawal cannot take more than that.`;
    }, true);
}

// ================================================================== cash page
const cashRoot = document.querySelector('[data-ub-cash]');
if (cashRoot) initCashPage(cashRoot);

function initCashPage(root) {
    const q = (selector) => document.querySelector(selector);
    const el = {
        loading: q('[data-cash-loading]'), none: q('[data-cash-none]'), current: q('[data-cash-current]'), error: q('[data-cash-error]'),
        meta: q('[data-cash-current-meta]'), link: q('[data-cash-current-link]'), suggested: q('[data-cash-suggested]'),
        opening: q('#pos-opening'), openForm: q('#pos-open-session-form'), openDialog: q('#pos-open-session'),
    };
    const state = { session: null, expected: '0' };

    async function loadCurrent() {
        try {
            const response = await api('cash/sessions/current');
            el.error.hidden = true;
            el.loading.hidden = true;
            state.session = response.data;
            if (!state.session) {
                state.expected = '0';
                el.current.hidden = true;
                el.none.hidden = false;
                const suggested = Number(response.suggested_opening || 0);
                el.opening.value = String(suggested);
                el.suggested.hidden = suggested <= 0;
                el.suggested.textContent = `The last session closed with ${money(suggested)} counted; it is proposed as the opening cash.`;
                return;
            }
            state.expected = response.summary.expected;
            el.none.hidden = true;
            el.current.hidden = false;
            el.meta.textContent = `Session #${state.session.id}, opened ${dateTimeText(state.session.opened_at)}${state.session.opened_name ? ` by ${state.session.opened_name}` : ''}.`;
            el.link.href = `/cash/sessions/${state.session.id}`;
            renderSums(el.current, response.summary, state.session);
            renderBreakdown(el.current.querySelector('[data-cash-breakdown]'), response.summary);
        } catch (error) {
            if (error?.isSessionExpired) return;
            el.loading.hidden = true;
            el.current.hidden = true;
            el.none.hidden = true;
            el.error.hidden = false;
        }
    }

    const history = createListPage({
        root: q('[data-cash-history]'), endpoint: 'cash/sessions', noun: ['session', 'sessions'], perPage: 10,
        render: (s) => {
            const node = fromTemplate('cash-session-row');
            const closed = s.status === 'closed';
            fill(node, {
                name: `Session #${s.id}`,
                when: closed ? `${dateTimeText(s.opened_at)} – ${dateTimeText(s.closed_at).slice(-5)}` : `Since ${dateTimeText(s.opened_at)}`,
                by: s.opened_name || '–', opening: money(s.opening_balance),
                expected: closed ? money(s.expected_closing) : '–', counted: closed ? money(s.counted_closing) : '–',
            });
            node.querySelector('a').href = `/cash/sessions/${s.id}`;
            const diff = node.querySelector('[data-slot="difference"]');
            if (closed) {
                const [variant, word, amount] = varianceWords(s.variance);
                diff.append(document.createTextNode(amount));
                if (word !== 'Matches') { diff.append(' '); diff.append(badge(variant, word)); }
            } else {
                diff.textContent = '–';
            }
            node.querySelector('[data-slot="status"]').append(closed ? badge('neutral', 'Closed') : badge('success', 'Open'));
            rowActions(node, { name: `session #${s.id}`, view: `/cash/sessions/${s.id}` });
            return node;
        },
    });

    function reload() { loadCurrent(); history.load(); }
    initDialogs(state, reload);
    el.openForm?.addEventListener('ub:api-success', () => {
        el.openDialog.close();
        toast('Cash session opened.', { variant: 'success' });
        reload();
    });
    q('[data-cash-refresh]').addEventListener('click', reload);
    q('[data-cash-retry]').addEventListener('click', reload);
    loadCurrent();
    history.load();
}

// ================================================================== session page
const sessionRoot = document.querySelector('[data-ub-cash-session]');
if (sessionRoot) initSessionPage(sessionRoot);

function initSessionPage(root) {
    const id = Number(root.dataset.ubCashSession);
    const q = (selector) => document.querySelector(selector);
    const el = {
        body: q('[data-session-body]'), error: q('[data-session-error]'), status: q('[data-session-status]'),
        details: q('[data-session-details]'), variance: q('[data-session-variance]'), varianceText: q('[data-session-variance-text]'),
    };
    const state = { session: null, expected: '0' };

    function render(session, summary) {
        const open = session.status === 'open';
        state.session = open ? session : null;
        state.expected = summary.expected;
        el.status.className = `ub-badge ub-badge--${open ? 'success' : 'neutral'}`;
        el.status.textContent = open ? 'Open' : 'Closed';
        document.querySelectorAll('[data-when-open]').forEach((node) => { node.hidden = !open; });
        document.querySelectorAll('[data-when-closed]').forEach((node) => { node.hidden = open; });
        root.querySelector('.ub-cash-figures')?.classList.toggle('ub-cash-figures--six', !open);
        document.querySelectorAll('[data-when-notes]').forEach((node) => { node.hidden = !session.notes; });
        fill(el.details, {
            opened: dateTimeText(session.opened_at), opened_by: session.opened_name ? `by ${session.opened_name}` : '',
            closed: dateTimeText(session.closed_at), closed_by: session.closed_name ? `by ${session.closed_name}` : '',
            notes: session.notes || '',
        });
        renderSums(root, summary, session);
        renderBreakdown(root.querySelector('[data-cash-breakdown]'), summary);
        const [, word, amount] = varianceWords(session.variance);
        el.variance.hidden = open || word === 'Matches';
        el.varianceText.textContent = `The drawer was ${word.toLowerCase()} by ${amount.replace(/^[+−]/, '')} at closing.`;
    }

    const movements = createListPage({
        root: q('[data-session-movements]'), endpoint: `cash/sessions/${id}`, noun: ['movement', 'movements'],
        rows: (response) => response.transactions.data,
        meta: (response) => response.transactions.meta,
        render: (t) => {
            const node = fromTemplate('cash-movement-row');
            fill(node, {
                time: dateTimeText(t.created_at), kind: KINDS[t.txn_type] || t.txn_type,
                description: t.description || '–', sub: t.description || '', by: t.full_name || '–',
            });
            const amount = node.querySelector('[data-slot="amount"]');
            const isIn = t.direction === 'in';
            amount.textContent = `${isIn ? '+' : '−'} ${money(t.amount)}`;
            amount.classList.add(isIn ? 'ub-amount--in' : 'ub-amount--out');
            amount.setAttribute('aria-label', `${isIn ? 'In' : 'Out'}: ${money(t.amount)}`);
            return node;
        },
        onLoaded: (response) => {
            el.error.hidden = true;
            el.body.hidden = false;
            render(response.data, response.summary);
        },
        onError: () => { el.body.hidden = true; el.error.hidden = false; },
    });

    initDialogs(state, () => movements.load());
    q('[data-session-retry]').addEventListener('click', () => movements.load());
    movements.load();
}

