/*
 * MyBudgetWay service worker — app shell and offline page.
 *
 * Privacy rule: no page, API response or financial figure is ever put in
 * this cache. Only static, fingerprinted assets (JS, CSS, fonts, icons) and
 * the offline page are stored. The offline page holds no figure: it shows
 * the copy the app keeps itself, encrypted, on the device (resources/js/offline),
 * which is erased at logout.
 *
 * Every other request goes to the network; when the network is down,
 * navigations show the offline page.
 */
const VERSION = 'mbw-shell-v3'; // v3: new visual identity (icons)
const PRECACHE = ['/manifest.webmanifest', '/icons/icon.svg', '/icons/icon-192.png', '/icons/icon-512.png'];

function isStaticAsset(url) {
    return url.origin === self.location.origin && (url.pathname.startsWith('/build/assets/') || url.pathname.startsWith('/icons/'));
}

// The offline page and every file it needs (its scripts, styles and their
// fonts), fetched again after each new version of the app.
async function refreshShell() {
    const cache = await caches.open(VERSION);
    const response = await fetch('/offline', { cache: 'no-store', credentials: 'same-origin' });
    if (!response.ok || response.redirected) return;
    const html = await response.clone().text();
    const assets = new Set(html.match(/\/build\/assets\/[A-Za-z0-9._\-]+/g) || []);
    for (const css of [...assets].filter((a) => a.endsWith('.css'))) {
        const res = await fetch(css).catch(() => null);
        if (!res || !res.ok) continue;
        await cache.put(css, res.clone());
        for (const m of (await res.text()).matchAll(/url\(["']?(\/build\/assets\/[^"')]+)["']?\)/g)) assets.add(m[1]);
    }
    await Promise.all([...assets].map((a) => cache.match(a).then((hit) => hit || cache.add(a).catch(() => {}))));
    await cache.put('/offline', response);
    // Files of older versions are dropped (other files come back on demand).
    for (const req of await cache.keys()) {
        const path = new URL(req.url).pathname;
        if (path.startsWith('/build/assets/') && !assets.has(path)) await cache.delete(req);
    }
}

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches
            .open(VERSION)
            .then((cache) => cache.addAll(PRECACHE))
            .then(() => refreshShell())
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) => Promise.all(keys.filter((k) => k !== VERSION).map((k) => caches.delete(k))))
            .then(() => self.clients.claim()),
    );
});

// The app asks for a fresh offline page after a new version (resources/js/offline).
self.addEventListener('message', (event) => {
    if (event.data && event.data.type === 'refresh-shell') event.waitUntil(refreshShell().catch(() => {}));
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') return;
    const url = new URL(request.url);

    // Static, versioned files: cache first.
    if (isStaticAsset(url)) {
        event.respondWith(
            caches.match(request).then(
                (cached) =>
                    cached ||
                    fetch(request).then((response) => {
                        if (response.ok) {
                            const copy = response.clone();
                            caches.open(VERSION).then((cache) => cache.put(request, copy));
                        }
                        return response;
                    }),
            ),
        );
        return;
    }

    // Pages: always the network (never cached). Offline → offline page.
    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match('/offline')));
    }
    // Everything else (Livewire, offline copy, exports, images of goals...): default network behaviour, no cache.
});
