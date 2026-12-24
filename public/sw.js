// Portal service worker (owner 2026-12-24): makes the portal installable as an app and shows a friendly page when the
// phone has no connection. It caches nothing else on purpose: every page is a signed-in business's own data, so it
// always comes from the server and is never left behind in a cache on a shared phone.
// Change CACHE when offline.html changes, so installed apps pick up the new copy.
const CACHE = 'portal-offline-v1';
const OFFLINE = '/offline.html';
const FILES = [OFFLINE, '/icons/icon-192.png'];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches
            .open(CACHE)
            .then((cache) => cache.addAll(FILES.map((url) => new Request(url, { cache: 'reload' }))))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) => Promise.all(keys.filter((key) => key !== CACHE).map((key) => caches.delete(key))))
            .then(() => self.clients.claim()),
    );
});

// Only full page loads are touched: straight to the network, the offline page if that fails. Inertia's in-app visits
// and every other request go to the network as normal.
self.addEventListener('fetch', (event) => {
    if (event.request.mode !== 'navigate') {
        return;
    }

    event.respondWith(fetch(event.request).catch(() => caches.match(OFFLINE)));
});
