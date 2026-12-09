// Offline mode, sending: the incomes and expenses typed without a connection
// are sent one by one, oldest first, each with the id the device gave it, so
// the server creates each one once whatever happens (two tabs, a lost answer).
//
// Answers: 201/200 → done (removed from the device) · 422 → kept, to correct
// · 403/404/409 → kept, refused (no access to the space any more) · 401/419
// → stop, the person logs in again · anything else or no network → stop and
// try again later. Nothing is ever dropped without the person seeing it.

import { exclusive } from './vault';
import { readQueue, updateQueue } from './store';

export const ATTENTION = 'attention';
export const REFUSED = 'refused';

function errorText(json, fallback) {
    const errors = json && json.errors ? Object.values(json.errors).flat() : [];
    return (errors.length ? errors.join(' ') : json?.message) || fallback;
}

/**
 * @param {string} account
 * @param {{ csrf: string, url: (space: string) => string, fetch?: typeof fetch, texts?: Record<string, string> }} opts
 */
export function syncQueue(account, opts) {
    const doFetch = opts.fetch || ((...a) => fetch(...a));
    const texts = opts.texts || {};
    return exclusive('mbw-offline-sync', async () => {
        const report = { sent: 0, created: 0, review: [], attention: 0, refused: 0, stopped: null };
        const done = new Set();
        for (;;) {
            const queue = await readQueue(account);
            const item = queue.find((i) => !i.status && !done.has(i.id));
            if (!item) break;
            done.add(item.id);

            let res;
            let json = null;
            try {
                res = await doFetch(opts.url(item.ws), {
                    method: 'POST',
                    credentials: 'same-origin',
                    redirect: 'manual',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': opts.csrf,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({ client_id: item.id, ...item.data }),
                });
                json = await res.clone().json().catch(() => null);
            } catch (e) {
                report.stopped = 'network';
                break;
            }

            const mark = (status, error) =>
                updateQueue(account, (q) => q.map((i) => (i.id === item.id ? { ...i, status, error, tried: Date.now() } : i)));

            if (res.status === 200 || res.status === 201) {
                await updateQueue(account, (q) => q.filter((i) => i.id !== item.id));
                report.sent++;
                if (res.status === 201) report.created++;
                if (json?.review && json.month) report.review.push(json.month);
            } else if (res.status === 422) {
                await mark(ATTENTION, errorText(json, texts.invalid || ''));
                report.attention++;
            } else if (res.status === 403 || res.status === 404 || res.status === 409) {
                await mark(REFUSED, json?.status === 'conflict' ? errorText(json, '') : texts.no_access || '');
                report.refused++;
            } else if (res.status === 401 || res.status === 419 || res.type === 'opaqueredirect' || (res.status >= 300 && res.status < 400)) {
                report.stopped = 'auth';
                break;
            } else {
                report.stopped = 'later';
                break;
            }
        }
        return report;
    });
}
