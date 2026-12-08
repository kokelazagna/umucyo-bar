// The open cash session as a payment form sees it (F4c: expenses, debt payments). Cash paid out (an
// expense) comes out of the open session and is refused beyond the cash expected in the drawer; cash
// received (a debt payment) goes into it and needs an open session. The note explains this before saving
// and a refusal from the server is turned into clear words. The server still decides (no rule here).
import { api } from '../api';
import { money } from './format';

const OTHER_METHODS = 'Mobile Money, Bank or Card';

/** @returns {Promise<{open: boolean, expected: number}|undefined>} undefined when the role cannot see the session */
export async function cashDrawer(canSee) {
    if (!canSee) return undefined;
    try {
        const response = await api('cash/sessions/current');
        return response.data ? { open: true, expected: Number(response.summary?.expected ?? 0) } : { open: false, expected: 0 };
    } catch {
        return undefined;
    }
}

export function amountNumber(input) {
    const value = Number(String(input?.value || '').replace(/,/g, '').trim());
    return Number.isFinite(value) ? value : 0;
}

/**
 * @param {HTMLElement} note
 * @param {{open: boolean, expected: number}|undefined} drawer
 * @param {'in'|'out'} direction  out = paid from the drawer, in = received into it
 */
export function renderCashNote(note, drawer, method, amount, direction) {
    let text;
    let tone = '';
    if (method !== 'cash') {
        text = direction === 'in' ? 'Received outside the cash drawer; the cash session is not touched.' : 'Paid outside the cash drawer; the cash session is not touched.';
    } else if (drawer === undefined) {
        text = direction === 'in' ? 'Cash received goes into the open cash session.' : 'Cash comes out of the open cash session and is refused if the drawer holds less than the amount.';
    } else if (!drawer.open) {
        text = `No cash session is open, so cash cannot be ${direction === 'in' ? 'received' : 'paid'} here. Choose ${OTHER_METHODS}, or open a cash session first (Cash sessions).`;
        tone = 'danger';
    } else if (direction === 'out' && amount > drawer.expected) {
        text = `The cash session holds ${money(drawer.expected)} in the drawer, less than ${money(amount)}. Pay with ${OTHER_METHODS}, or add cash to the session first.`;
        tone = 'danger';
    } else {
        text = direction === 'in' ? 'Goes into the open cash session.' : `Taken from the open cash session, which holds ${money(drawer.expected)} in the drawer.`;
    }
    note.textContent = text;
    note.className = `ub-cash-note${tone ? ` ub-cash-note--${tone}` : ''}`;
}

/** A clear message for a cash refusal from the server, or null for any other error. */
export function cashRefusal(errors, amount, direction) {
    const messages = Object.values(errors || {}).flat().map(String);
    const short = messages.find((m) => /^Not enough cash in the drawer/i.test(m));
    if (short) {
        const expected = short.match(/Expected cash is ([\d,.]+) RWF/i)?.[1];
        return `Cash refused by the cash session: the drawer holds ${expected ? `${expected} RWF` : 'less'}${amount ? `, less than ${money(amount)}` : ''}. Pay with ${OTHER_METHODS}, or add cash to the session (deposit) first.`;
    }
    if (messages.some((m) => /cash session/i.test(m))) {
        return `Cash refused: no cash session is open. Cash ${direction === 'in' ? 'received must go into' : 'paid must come out of'} the till. Choose ${OTHER_METHODS}, or open a cash session first (Cash sessions).`;
    }
    return null;
}
