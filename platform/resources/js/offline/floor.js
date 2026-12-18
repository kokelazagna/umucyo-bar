// Tables on this device (F7b, D-132): the floor as the server last showed it, plus what was done here and is
// not sent yet. Every figure is a preview: the server bills the orders and checks the payments when they arrive.
import { cents } from '../lib/format';
import { keptRow, waitingItems } from './index';

/**
 * What waits on this device for one table. `session` is the open tab the server knows (0 = none).
 * `closed`: that tab was paid in full here, so later orders belong to new guests.
 * Amounts are cents. Items carry `table: {id, code, session, amount, closes}` (see table-order.js, tables.js).
 */
export function localTable(tableId, session = 0) {
    const none = () => ({ orders: 0, amount: 0, paid: 0, lines: [], drafts: [] });
    let here = { ...none(), closed: false };
    waitingItems().filter((i) => i.table && Number(i.table.id) === Number(tableId)).forEach((i) => {
        if (i.type === 'table_settle') {
            if (i.table.closes) here = { ...none(), closed: !!session };
            else here.paid += i.table.amount;
            return;
        }
        here.orders += 1;
        here.amount += i.table.amount;
        here.lines.push(...(i.table.lines || []));
        here.drafts.push(...(i.payload.draft?.items || []));
    });
    return here;
}

/** The tab an order belongs to, for the server: never the bill of guests who paid or came later. */
export function orderTarget(row) {
    const session = Number(row.session_id || 0);
    if (!session) return { table_id: Number(row.id) };
    return localTable(row.id, session).closed ? { table_id: Number(row.id), not_session_id: session } : { table_id: Number(row.id), session_id: session };
}

/** Amount due on a floor row, in cents, with what waits here. */
export function dueOn(row) {
    const here = localTable(row.id, Number(row.session_id || 0));
    if (here.closed || !row.session_id) return here.amount - here.paid;
    return Math.max(0, cents(row.sale_total || 0) + here.amount - cents(row.sale_paid || 0) - here.paid);
}

/**
 * One tab from this device: the copy of its page when that is the latest, else the figures of the floor.
 * `stale`: the bill changed after its lines were saved here. `taking`: a round whose lines are not here.
 * @returns {Promise<{tab: object, stale: boolean, taking: boolean}|null>}
 */
export async function tabOnDevice(id, everyTable) {
    const [detail, floor] = await Promise.all([keptRow(`tab:${id}`), keptRow('floor')]);
    const row = floor?.value.data.find((t) => Number(t.session_id) === id);
    const tab = detail?.value;
    if (tab && (!floor || detail.at >= floor.at || (!row && !everyTable))) return { tab, stale: false, taking: false };
    if (!row) return tab ? { tab: { ...tab, status: 'closed' }, stale: false, taking: false } : null;

    const bill = tab?.sale;
    const same = row.sale_id ? (bill && cents(bill.total_amount) === cents(row.sale_total) && cents(bill.amount_paid) === cents(row.sale_paid)) : !bill;
    const known = tab?.draft_items || [];
    const taking = Number(row.draft_orders) > 0;
    return {
        tab: {
            id, orders: [], ...tab, status: 'open', table_id: row.id, table_code: row.code, area_name: row.area_name, opened_at: row.session_opened_at, waiter_name: row.waiter_name,
            draft_items: taking ? known : [],
            sale: row.sale_id ? { items: [], ...bill, id: row.sale_id, receipt_no: row.sale_receipt, subtotal: row.sale_subtotal, discount: row.sale_discount, total_amount: row.sale_total, amount_paid: row.sale_paid } : null,
        },
        stale: !same,
        taking: taking && !tab,
    };
}
