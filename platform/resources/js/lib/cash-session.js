// Cash-session status shared by the POS and the table tab: the badge, the "no session" alert and
// opening a session (POST cash/sessions through the form in pos/partials/cash-session.blade.php).
// Closing a session belongs to F4 (D-068).
import { api } from '../api';
import { toast } from '../ui/toast';

/** @param {{ onChange: (session: object|null|undefined) => void }} options */
export function createCashSession({ onChange }) {
    const q = (selector) => document.querySelector(selector);
    const el = {
        badge: q('[data-pos-session-badge]'), text: q('[data-pos-session-text]'), alert: q('[data-pos-no-session]'),
        form: q('#pos-open-session-form'), opening: q('#pos-opening'), dialog: q('#pos-open-session'),
    };
    let session; // undefined = unknown, null = none open, object = open

    async function load() {
        try {
            const response = await api('cash/sessions/current');
            session = response.data;
            if (!session && el.opening && el.opening.value === '') el.opening.value = String(Number(response.suggested_opening || 0));
        } catch (error) {
            if (error?.isSessionExpired) return;
            session = undefined;
        }
        render();
    }

    function render() {
        const open = !!session;
        el.badge.className = `ub-badge ub-badge--${open ? 'success' : (session === null ? 'warning' : 'neutral')}`;
        el.text.textContent = open ? `Cash session open since ${String(session.opened_at || '').slice(11, 16)}`
            : (session === null ? 'No cash session' : 'Cash session unknown');
        el.alert.hidden = session !== null;
        onChange(session);
    }

    el.form?.addEventListener('ub:api-success', (event) => {
        el.dialog.close();
        session = event.detail?.data || null;
        toast('Cash session opened.', { variant: 'success' });
        load();
    });

    return { load, current: () => session };
}
