// Signed-in shell behaviours (F1): sign out, organization switch, session expiry, password visibility.
import { api } from '../api';
import { toast } from './toast';
import { beforeSignOut, settled, signOutLater } from '../offline';

const USER_KEYS = ['ub-theme', 'ub-sidebar'];

export function initAccount() {
    document.addEventListener('click', async (event) => {
        const logout = event.target.closest('[data-ub-logout]');
        if (logout) {
            logout.disabled = true;
            const platform = !!logout.dataset.ubLogout;
            if (!platform && !(await beforeSignOut())) { logout.disabled = false; return; } // D-132 Q3
            try {
                await api(logout.dataset.ubLogout || 'auth/logout', { method: 'POST', quietSession: true, timeout: 15000 });
            } catch (error) {
                if (error.isNetwork && !platform) signOutLater(); // otherwise: signed out already
            }
            // The platform console keeps its theme on this device only, so its sign-out leaves the choice in place.
            if (!logout.dataset.ubLogout) USER_KEYS.forEach((key) => { try { localStorage.removeItem(key); } catch { /* ignore */ } });
            window.location.assign(logout.dataset.ubLogoutTo || '/login');
            return;
        }

        const org = event.target.closest('[data-ub-switch-org]');
        if (org) {
            if (org.getAttribute('aria-checked') === 'true') return;
            try {
                await settled();
                await api('auth/organization', { method: 'POST', body: { membership_id: Number(org.dataset.ubSwitchOrg) } });
                window.location.assign('/');
            } catch (error) {
                toast(error.message, { variant: 'danger' });
            }
            return;
        }

        const eye = event.target.closest('[data-ub-password-toggle]');
        if (eye) {
            const input = document.getElementById(eye.getAttribute('aria-controls'));
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            eye.setAttribute('aria-pressed', String(show));
            eye.querySelector('use')?.setAttribute('href', show ? '#i-eye-off' : '#i-eye');
            eye.querySelector('.ub-visually-hidden').textContent = show ? 'Hide password' : 'Show password';
        }
    });

    // Any API call that finds the session gone: offer to sign in again and come back here.
    const dialog = document.getElementById('ub-session-dialog');
    if (dialog) {
        const link = dialog.querySelector('[data-ub-session-login]');
        document.addEventListener('ub:session-expired', () => {
            if (dialog.open) return;
            const back = window.location.pathname + window.location.search + window.location.hash;
            // The platform console passes its own sign-in page (data-ub-session-fixed); keep it as is.
            if (!link.hasAttribute('data-ub-session-fixed')) link.href = `/login?return=${encodeURIComponent(back)}`;
            dialog.showModal();
        });
        dialog.addEventListener('cancel', (event) => event.preventDefault()); // a decision is needed
    }

    // Toasts requested by other modules without importing toast.js.
    document.addEventListener('ub:toast', (event) => toast(event.detail.message, { variant: event.detail.variant }));
}
