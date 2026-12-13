// File downloads with the session (F5, shared since 2026-12-13): the file is fetched, so a refusal
// (no permission, too many rows, server error) becomes a message instead of a saved or shown JSON
// error. Used by the report exports and the organization data export.
import { toast } from '../ui/toast';

/**
 * @param {URL|string} url same-origin API address of the file
 * @param {HTMLElement} button locked (disabled, aria-busy) while the file is prepared
 * @param {string} fallbackName file name when the answer has no Content-Disposition
 */
export async function downloadFile(url, button, fallbackName) {
    button.disabled = true;
    button.setAttribute('aria-busy', 'true');
    try {
        const response = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        if (!response.ok) {
            const data = await response.json().catch(() => null);
            if (response.status === 401 || response.status === 419) {
                document.dispatchEvent(new CustomEvent('ub:session-expired'));
                return;
            }
            const first = data?.errors ? Object.values(data.errors)[0]?.[0] : null;
            toast(first || data?.message || 'The file could not be prepared. Try again in a moment.', { variant: 'danger', title: 'Download refused' });
            return;
        }
        const blob = await response.blob();
        const name = (response.headers.get('Content-Disposition') || '').match(/filename="?([^";]+)"?/)?.[1] || fallbackName;
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = name;
        document.body.append(link);
        link.click();
        link.remove();
        setTimeout(() => URL.revokeObjectURL(link.href), 1000);
        toast(`${name} downloaded.`, { variant: 'success' });
    } catch {
        toast('You appear to be offline. Check the connection and try again.', { variant: 'danger', title: 'Download failed' });
    } finally {
        button.disabled = false;
        button.removeAttribute('aria-busy');
    }
}
