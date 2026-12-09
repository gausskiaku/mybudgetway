// Offline mode, data kept on the device (always through the vault, encrypted):
// - "snap:<space>"  latest figures of a space (read only), dropped after 30 days;
// - "index"         the spaces that have a copy, and the last one opened;
// - "queue"         incomes and expenses typed without a connection, not sent yet.
// Plain values: "owner" (a keyed hash of the account, never its id or email)
// and "locked" (the account was seen logged out: figures erased, nothing shown).

import { exclusive, raw, seal, supported, unseal, wipe } from './vault';

export const MAX_AGE = 30 * 24 * 3600 * 1000;

export { supported, wipe };

export const owner = () => raw.get('owner');

export async function isLocked() {
    return (await raw.get('locked')) === true;
}

/** An authenticated page: another account's data never stays on the device. */
export async function enter(account) {
    const previous = await raw.get('owner');
    if (previous && previous !== account) await wipe();
    await raw.set('owner', account);
    await raw.set('locked', false);
}

/**
 * A page seen logged out (session over, another person on the device): the
 * figures are erased; expenses not sent yet stay encrypted and hidden until
 * the same person logs in again (they are sent then).
 */
export async function lock() {
    // Nothing kept on this device: do not even create the storage.
    if (indexedDB.databases && !(await indexedDB.databases()).some((d) => d.name === 'mbw-offline')) return;
    if (!(await raw.get('owner'))) return;
    await dropFigures();
    await raw.set('locked', true);
}

/** Erases the copies of figures (offline mode switched off by the admin). */
export async function dropFigures() {
    for (const k of await raw.keys()) {
        if (String(k).startsWith('snap:') || k === 'index') await raw.del(k);
    }
}

// ---- Figures -------------------------------------------------------------

export async function saveSnapshot(account, snap) {
    const id = snap.workspace.id;
    await seal(account, 'snap:' + id, snap);
    await exclusive('mbw-offline-index', async () => {
        const index = (await unseal(account, 'index')) || { spaces: {} };
        const w = snap.workspace;
        index.spaces[id] = { id, name: w.name, color: w.color, currency: w.currency, at: Date.parse(snap.generated_at) || Date.now() };
        index.last = id;
        await seal(account, 'index', index);
    });
}

export async function loadIndex(account) {
    const index = (await unseal(account, 'index')) || { spaces: {} };
    const now = Date.now();
    for (const [id, s] of Object.entries(index.spaces)) {
        if (!s.at || now - s.at > MAX_AGE) delete index.spaces[id];
    }
    return index;
}

export async function loadSnapshot(account, id) {
    const snap = await unseal(account, 'snap:' + id);
    if (!snap) return null;
    if (Date.now() - (Date.parse(snap.generated_at) || 0) > MAX_AGE) {
        await raw.del('snap:' + id);
        return null;
    }
    return snap;
}

/** Copies of spaces the person no longer belongs to are erased. */
export async function keepSpaces(account, ids) {
    const keep = new Set(ids);
    await exclusive('mbw-offline-index', async () => {
        const index = await unseal(account, 'index');
        let changed = false;
        for (const k of await raw.keys()) {
            const key = String(k);
            if (key.startsWith('snap:') && !keep.has(key.slice(5))) await raw.del(key);
        }
        if (index) {
            for (const id of Object.keys(index.spaces)) {
                if (!keep.has(id)) {
                    delete index.spaces[id];
                    changed = true;
                }
            }
            if (index.last && !keep.has(index.last)) {
                index.last = null;
                changed = true;
            }
            if (changed) await seal(account, 'index', index);
        }
    });
}

// ---- Expenses waiting to be sent ------------------------------------------

export async function readQueue(account) {
    const q = await unseal(account, 'queue');
    return Array.isArray(q) ? q : [];
}

/** Read-modify-write of the queue, one tab at a time. */
export function updateQueue(account, fn) {
    return exclusive('mbw-offline-queue', async () => {
        const q = await readQueue(account);
        const next = (await fn(q)) ?? q;
        await seal(account, 'queue', next);
        return next;
    });
}

export function newId() {
    if (crypto.randomUUID) return crypto.randomUUID();
    const b = crypto.getRandomValues(new Uint8Array(16));
    b[6] = (b[6] & 0x0f) | 0x40;
    b[8] = (b[8] & 0x3f) | 0x80;
    const h = [...b].map((x) => x.toString(16).padStart(2, '0')).join('');
    return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
}
