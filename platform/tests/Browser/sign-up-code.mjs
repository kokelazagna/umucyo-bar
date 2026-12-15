// D-130: the newest sign-up code sent to an address, from the local `log` mailer.
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

export function signUpCode(email) {
    const log = readFileSync(fileURLToPath(new URL('../../storage/logs/laravel.log', import.meta.url)), 'utf8');
    const mail = log.lastIndexOf(`To: ${email}`);
    return mail < 0 ? '' : (log.slice(mail).match(/Subject: Your Umucyo Bar code: (\d{6})/)?.[1] ?? '');
}
