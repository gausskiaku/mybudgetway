// Offline mode, storage: everything kept on the device for offline use is
// encrypted (AES-GCM 256) with a key made on this device, that scripts can
// use but never read out (non-extractable CryptoKey). Each record is bound
// to its owner and its name (additional data), so a copy of one person's
// figures can never be read as another person's.
//
// Nothing is ever stored in clear: without IndexedDB or WebCrypto (private
// windows of some browsers, http://), the offline mode simply stays off.

const DB_NAME = 'mbw-offline';
const STORE = 'kv';
const enc = new TextEncoder();
const dec = new TextDecoder();

let dbPromise = null;

export function supported() {
    return typeof indexedDB !== 'undefined' && !!globalThis.crypto?.subtle && globalThis.isSecureContext !== false;
}

function openDb() {
    if (dbPromise) return dbPromise;
    dbPromise = new Promise((resolve, reject) => {
        const req = indexedDB.open(DB_NAME, 1);
        req.onupgradeneeded = () => req.result.createObjectStore(STORE);
        req.onsuccess = () => {
            const db = req.result;
            // Another tab erases the data (logout): let it.
            db.onversionchange = () => {
                db.close();
                dbPromise = null;
            };
            resolve(db);
        };
        req.onerror = () => reject(req.error);
        req.onblocked = () => reject(new Error('offline store blocked'));
    }).catch((e) => {
        dbPromise = null;
        throw e;
    });
    return dbPromise;
}

function tx(mode, fn) {
    return openDb().then(
        (db) =>
            new Promise((resolve, reject) => {
                const t = db.transaction(STORE, mode);
                const store = t.objectStore(STORE);
                let out;
                Promise.resolve(fn(store, (v) => (out = v))).catch(reject);
                t.oncomplete = () => resolve(out);
                t.onerror = () => reject(t.error);
                t.onabort = () => reject(t.error);
            }),
    );
}

const request = (req) => new Promise((resolve, reject) => {
    req.onsuccess = () => resolve(req.result);
    req.onerror = () => reject(req.error);
});

export const raw = {
    get: (key) => tx('readonly', (s, done) => request(s.get(key)).then(done)),
    set: (key, value) => tx('readwrite', (s) => s.put(value, key)),
    del: (key) => tx('readwrite', (s) => s.delete(key)),
    keys: () => tx('readonly', (s, done) => request(s.getAllKeys()).then(done)),
};

async function key() {
    let k = await raw.get('key');
    if (!k) {
        k = await crypto.subtle.generateKey({ name: 'AES-GCM', length: 256 }, false, ['encrypt', 'decrypt']);
        await raw.set('key', k);
    }
    return k;
}

const aad = (owner, name) => enc.encode(`mbw|${owner}|${name}`);

/** Encrypts and stores a value for this owner. */
export async function seal(owner, name, value) {
    const iv = crypto.getRandomValues(new Uint8Array(12));
    const data = await crypto.subtle.encrypt({ name: 'AES-GCM', iv, additionalData: aad(owner, name) }, await key(), enc.encode(JSON.stringify(value)));
    await raw.set(name, { iv, data, at: Date.now() });
}

/** Reads a value of this owner; null when absent, of someone else, or damaged. */
export async function unseal(owner, name) {
    const box = await raw.get(name);
    if (!box || !box.iv || !box.data) return null;
    try {
        const plain = await crypto.subtle.decrypt({ name: 'AES-GCM', iv: box.iv, additionalData: aad(owner, name) }, await key(), box.data);
        return JSON.parse(dec.decode(plain));
    } catch (e) {
        await raw.del(name).catch(() => {});
        return null;
    }
}

/** Erases everything kept for offline use (key included). */
export async function wipe() {
    if (typeof indexedDB === 'undefined') return;
    try {
        const db = await dbPromise;
        db?.close();
    } catch (e) {
        // Not opened: nothing to close.
    }
    dbPromise = null;
    await new Promise((resolve) => {
        const req = indexedDB.deleteDatabase(DB_NAME);
        req.onsuccess = req.onerror = req.onblocked = () => resolve();
    });
}

/** Runs fn alone across the tabs of this browser (Web Locks), or directly when unsupported. */
export function exclusive(name, fn) {
    if (navigator.locks?.request) return navigator.locks.request(name, fn);
    return fn();
}
