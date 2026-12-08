// Display formatting for page scripts, the same output as App\Support\View\Format (legacy rwf()).
// Display only: amounts that are saved are always computed again by the server.

const whole = new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 });
const dateTime = new Intl.DateTimeFormat('en-GB', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', hour12: false });

/** "1,500 RWF" from a number or a decimal string such as "1500.00". */
export function money(value) {
    return `${whole.format(Number(value) || 0)} RWF`;
}

export function number(value) {
    return whole.format(Number(value) || 0);
}

/** Axis labels: "1.5M", "250k" (App\Support\View\Format::compact). */
export function compact(value) {
    const n = Number(value) || 0;
    for (const [size, suffix] of [[1e9, 'B'], [1e6, 'M'], [1e3, 'k']]) {
        if (Math.abs(n) >= size) return `${(n / size).toFixed(1).replace(/\.0$/, '')}${suffix}`;
    }
    return whole.format(n);
}

/** Decimal string → integer cents (no floating-point drift in previews). */
export function cents(value) {
    const n = Number(String(value ?? '').replace(/,/g, '').trim());
    return Number.isFinite(n) ? Math.round(n * 100) : NaN;
}

export function fromCents(c) {
    return c / 100;
}

/** "2026-12-08 14:05:00" (server, Africa/Kigali) → "08 Dec 2026, 14:05", without a timezone shift. */
export function dateTimeText(value) {
    if (!value) return '';
    const m = String(value).match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/);
    if (!m) return String(value);
    return dateTime.format(new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]), Number(m[4]), Number(m[5])));
}

const day = new Intl.DateTimeFormat('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });

/** "2026-12-08" (a stored date) → "08 Dec 2026", without a timezone shift. */
export function dateText(value) {
    const m = String(value || '').match(/^(\d{4})-(\d{2})-(\d{2})/);
    return m ? day.format(new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]))) : '';
}

/** Today in Africa/Kigali as YYYY-MM-DD (default purchase date). */
export function todayKigali() {
    return new Intl.DateTimeFormat('en-CA', { timeZone: 'Africa/Kigali', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());
}

export const METHOD_LABELS = { cash: 'Cash', mobile_money: 'Mobile Money', bank: 'Bank', card: 'Card' };
