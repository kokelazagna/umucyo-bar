// Quick periods shared by the dashboard and the reports (F5, owner 2026-12-08: the same period bar on
// both). Dates are days in Africa/Kigali, the server's day; the week starts on Monday like the weekly
// report and the dashboard's "This week". Display and request values only: the server checks them again.
import { todayKigali } from './format';

const ymd = (d) => d.toISOString().slice(0, 10);
const parse = (s) => new Date(`${s}T00:00:00Z`);

/** [from, to] of a quick period, or null. Keys: today, yesterday, week, month, last_month, year. */
export function presetRange(key, today = todayKigali()) {
    const t = parse(today);
    const y = t.getUTCFullYear();
    const m = t.getUTCMonth();
    switch (key) {
        case 'today': return [today, today];
        case 'yesterday': { const d = new Date(t); d.setUTCDate(d.getUTCDate() - 1); return [ymd(d), ymd(d)]; }
        case 'week': { const d = new Date(t); d.setUTCDate(d.getUTCDate() - ((d.getUTCDay() + 6) % 7)); return [ymd(d), today]; }
        case 'month': return [ymd(new Date(Date.UTC(y, m, 1))), today];
        case 'last_month': return [ymd(new Date(Date.UTC(y, m - 1, 1))), ymd(new Date(Date.UTC(y, m, 0)))];
        case 'year': return [ymd(new Date(Date.UTC(y, 0, 1))), today];
        default: return null;
    }
}

/** Marks the chip whose range equals [from, to] (aria-pressed); rangeOf(chip) gives a chip's range. */
export function markPreset(chips, from, to, rangeOf) {
    chips.forEach((chip) => {
        const range = rangeOf(chip);
        chip.setAttribute('aria-pressed', String(!!range && range[0] === from && range[1] === to));
    });
}
