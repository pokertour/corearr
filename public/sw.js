/*
 * CoreArr service worker.
 *
 * - Never caches authenticated HTML or Livewire/API responses (they contain
 *   private data and CSRF tokens): navigations are network-first and fall back
 *   to a static offline page.
 * - Static build assets and icons are cached (stale-while-revalidate).
 * - Handles Web Push notifications and their click-through.
 */
const VERSION = 'corearr-v3';
const STATIC_CACHE = `${VERSION}-static`;
const OFFLINE_URL = '/offline';
const PRECACHE = [OFFLINE_URL, '/assets/logo/logo.svg', '/assets/logo/web-app-manifest-192x192.png', '/manifest.webmanifest'];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(STATIC_CACHE)
            .then((cache) => cache.addAll(PRECACHE))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((key) => !key.startsWith(VERSION)).map((key) => caches.delete(key))))
            .then(() => self.clients.claim()),
    );
});

const isStaticAsset = (url) =>
    url.origin === self.location.origin &&
    (url.pathname.startsWith('/build/') || url.pathname.startsWith('/assets/') || url.pathname.startsWith('/fonts/'));

self.addEventListener('fetch', (event) => {
    const { request } = event;

    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);

    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request).catch(async () => (await caches.match(OFFLINE_URL)) || Response.error()),
        );
        return;
    }

    if (isStaticAsset(url)) {
        event.respondWith(
            caches.open(STATIC_CACHE).then(async (cache) => {
                const cached = await cache.match(request);
                const network = fetch(request)
                    .then((response) => {
                        if (response.ok) {
                            cache.put(request, response.clone());
                        }
                        return response;
                    })
                    .catch(() => cached);

                return cached || network;
            }),
        );
    }
});

self.addEventListener('push', (event) => {
    let payload = {};

    try {
        payload = event.data ? event.data.json() : {};
    } catch {
        payload = { title: 'CoreArr', body: event.data ? event.data.text() : '' };
    }

    const title = payload.title || 'CoreArr';
    const options = {
        body: payload.body || '',
        icon: payload.icon || '/assets/logo/web-app-manifest-192x192.png',
        badge: payload.badge || '/assets/logo/badge-96x96.png',
        image: payload.image,
        tag: payload.tag,
        renotify: !!payload.renotify,
        requireInteraction: !!payload.requireInteraction,
        data: payload.data || {},
        actions: payload.actions || [],
        timestamp: Date.now(),
    };

    event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    const rawUrl = (event.notification.data && event.notification.data.url) || '/dashboard';
    const target = new URL(rawUrl, self.location.origin);

    // Only ever open same-origin pages from a notification.
    const path = target.origin === self.location.origin ? target.pathname + target.search : '/dashboard';

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clients) => {
            const client = clients.find((candidate) => new URL(candidate.url).origin === self.location.origin);

            if (client) {
                client.postMessage({ type: 'navigate', url: path });
                return client.focus();
            }

            return self.clients.openWindow(path);
        }),
    );
});

self.addEventListener('pushsubscriptionchange', (event) => {
    // The browser rotated the subscription: the app re-subscribes on next visit.
    event.waitUntil(Promise.resolve());
});
