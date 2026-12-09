/*
 * Keeps the offline ID card checker (/id-checker/offline, ADR 0067) opening
 * with no network. It controls that one page only.
 *
 * - The page itself: fetched fresh when there is a network, from the kept copy
 *   when there is none. The page carries the public keys, so a fresh copy also
 *   refreshes the keys.
 * - Built files (/build/…) have a fingerprint in their name and never change:
 *   kept copy first.
 * - Other pictures, fonts, styles and scripts of this site: fresh when
 *   possible, kept copy otherwise.
 * - Everything else (form posts, data calls) is left alone.
 */
const CACHE = 'id-checker-offline-v1';
const PAGE = '/id-checker/offline';

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

// The page loads its files before this worker controls it, so it sends the
// list once the worker is ready and they are kept from there.
self.addEventListener('message', (event) => {
    const urls = event.data && event.data.type === 'keep' ? event.data.urls : null;
    if (!Array.isArray(urls)) {
        return;
    }
    event.waitUntil(
        caches.open(CACHE).then((cache) => Promise.all(
            urls
                .filter((url) => typeof url === 'string' && new URL(url, self.location.origin).origin === self.location.origin)
                .map((url) => cache.add(url).catch(() => undefined)),
        )).then(() => event.source && event.source.postMessage({ type: 'kept' })),
    );
});

async function freshThenKept(request, key) {
    const cache = await caches.open(CACHE);
    try {
        const response = await fetch(request);
        if (response.ok) {
            cache.put(key, response.clone());
        }

        return response;
    } catch (error) {
        const kept = await cache.match(key);
        if (kept) {
            return kept;
        }
        throw error;
    }
}

async function keptThenFresh(request) {
    const cache = await caches.open(CACHE);
    const kept = await cache.match(request);
    if (kept) {
        return kept;
    }
    const response = await fetch(request);
    if (response.ok) {
        cache.put(request, response.clone());
    }

    return response;
}

self.addEventListener('fetch', (event) => {
    const request = event.request;
    const url = new URL(request.url);
    if (request.method !== 'GET' || url.origin !== self.location.origin) {
        return;
    }

    if (request.mode === 'navigate') {
        if (url.pathname === PAGE) {
            event.respondWith(freshThenKept(request, PAGE));
        }

        return;
    }

    // An in-app page visit asks for data, not a document: leave it to the network.
    if (request.headers.get('X-Inertia')) {
        return;
    }

    if (url.pathname.startsWith('/build/')) {
        event.respondWith(keptThenFresh(request));
    } else if (['image', 'font', 'style', 'script'].includes(request.destination)) {
        event.respondWith(freshThenKept(request, request));
    }
});
