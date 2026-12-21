// D-120: the platform sign-in's second step, and the authenticator app and backup codes on the Profile page.
// The server decides everything; the QR code is drawn here, so the secret is never sent anywhere else.
import { toast } from '../ui/toast';
import { qrSvg } from '../lib/qr';
import { leave } from '../lib/leave';

// ============================================================== Sign-in: password, then code
const signIn = document.querySelector('[data-platform-login]');
if (signIn) {
    const password = signIn.querySelector('[data-login-password]');
    const second = signIn.querySelector('[data-login-code]');
    const next = signIn.dataset.next;
    const show = (code) => {
        password.hidden = code;
        second.hidden = !code;
        (code ? second.querySelector('[name="code"]') : password.querySelector('[name="password"]')).focus();
    };
    password.querySelector('form').addEventListener('ub:api-success', (event) => {
        if (event.detail?.second_factor) show(true);
        else leave(next, event.target.querySelector('button[type="submit"]'));
    });
    second.querySelector('form').addEventListener('ub:api-success', (event) => leave(next, event.target.querySelector('button[type="submit"]')));
    second.querySelector('[data-login-back]').addEventListener('click', () => {
        signIn.querySelectorAll('form').forEach((form) => form.reset());
        show(false);
    });
}

// ============================================================== Profile: authenticator app
const security = document.querySelector('[data-authenticator]');
if (security) {
    const part = (name) => security.querySelector(`[data-authenticator-step="${name}"]`);
    const steps = [...security.querySelectorAll('[data-authenticator-step]')];
    const go = (name) => {
        steps.forEach((step) => { step.hidden = step.dataset.authenticatorStep !== name; });
        const heading = part(name).querySelector('h3');
        heading.tabIndex = -1;
        heading.focus();
    };

    let codes = [];
    const showCodes = (list) => {
        codes = list;
        security.querySelector('[data-backup-codes]').replaceChildren(...list.map((code) => {
            const li = document.createElement('li');
            li.className = 'ub-num';
            li.textContent = code;
            return li;
        }));
        document.querySelectorAll('dialog[open]').forEach((dialog) => dialog.close());
        go('codes');
    };

    part('start')?.querySelector('form').addEventListener('ub:api-success', (event) => {
        const { secret, uri } = event.detail.data;
        security.querySelector('[data-authenticator-qr]').replaceChildren(qrSvg(uri, 'QR code for your authenticator app'));
        security.querySelector('[data-authenticator-key]').textContent = secret.match(/.{1,4}/g).join(' ');
        security.querySelector('[data-authenticator-link]').href = uri;
        go('scan');
        part('scan').querySelector('[name="code"]').value = '';
    });
    part('scan')?.querySelector('form').addEventListener('ub:api-success', (event) => showCodes(event.detail.data.backup_codes));
    document.querySelector('[data-new-codes-form]')?.addEventListener('ub:api-success', (event) => showCodes(event.detail.data.backup_codes));

    const text = () => `ServeGrid platform: backup codes for ${security.dataset.username}\nEach code works once. Keep them away from your password.\n\n${codes.join('\n')}\n`;
    security.querySelector('[data-codes-download]').addEventListener('click', () => {
        const url = URL.createObjectURL(new Blob([text()], { type: 'text/plain' }));
        const link = document.createElement('a');
        link.href = url;
        link.download = 'servegrid-backup-codes.txt';
        link.click();
        URL.revokeObjectURL(url);
    });
    security.querySelector('[data-codes-copy]').addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(text());
            toast('Backup codes copied.', { variant: 'success' });
        } catch {
            toast('The codes could not be copied. Download them instead.', { variant: 'danger' });
        }
    });
    const saved = security.querySelector('[data-codes-saved]');
    const done = security.querySelector('[data-codes-done]');
    saved.addEventListener('change', () => { done.disabled = !saved.checked; });
    done.addEventListener('click', () => window.location.reload());
}
