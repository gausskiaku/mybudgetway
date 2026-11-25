/*
 * MyBudgetWay service worker — offline shell only.
 *
 * Privacy rule: no page, API response or financial figure is ever cached.
 * Only static, fingerprinted assets (JS, CSS, fonts, icons) and the offline
 * page are stored. Every other request goes to the network; when the
 * network is down, navigations show the offline page.
 */
const VERSION = 'mbw-shell-v1';
const PRECACHE = ['/offline', '/manifest.webmanifest', '/icons/icon.svg', '/icons/icon-192.png', '/icons/icon-512.png'];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(VERSION).then((cache) => cache.addAll(PRECACHE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) => Promise.all(keys.filter((k) => k !== VERSION).map((k) => caches.delete(k))))
            .then(() => self.clients.claim()),
    );
});

function isStaticAsset(url) {
    return url.origin === self.location.origin && (url.pathname.startsWith('/build/assets/') || url.pathname.startsWith('/icons/'));
}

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
    // Everything else (Livewire, exports, images of goals...): default network behaviour, no cache.
});
