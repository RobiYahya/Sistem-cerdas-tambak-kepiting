const CACHE_PREFIX = 'aquacrab-pwa-';
const CACHE_NAME = CACHE_PREFIX + 'release-4';
const OFFLINE_PAGE = '/offline.html';
const OFFLINE_ICON = '/icons/icon-192.png';

self.addEventListener('install', event => {
    event.waitUntil((async () => {
        const cache = await caches.open(CACHE_NAME);
        await cache.addAll([OFFLINE_PAGE, OFFLINE_ICON].map(path => new Request(path, {
            cache: 'reload',
            credentials: 'omit',
        })));
        await self.skipWaiting();
    })());
});

self.addEventListener('activate', event => {
    event.waitUntil((async () => {
        const keys = await caches.keys();
        await Promise.all(keys.filter(key => key.startsWith(CACHE_PREFIX) && key !== CACHE_NAME).map(key => caches.delete(key)));
        await self.clients.claim();
    })());
});

self.addEventListener('fetch', event => {
    const request = event.request;
    const url = new URL(request.url);
    if (request.method !== 'GET' || url.origin !== self.location.origin) return;

    if (request.mode === 'navigate') {
        event.respondWith(fetch(request, { cache: 'no-store' }).catch(async () => {
            const cache = await caches.open(CACHE_NAME);
            return await cache.match(OFFLINE_PAGE) ?? Response.error();
        }));
    } else if (request.destination === 'image' && url.pathname === OFFLINE_ICON && !url.search) {
        event.respondWith(fetch(request).catch(async () => {
            const cache = await caches.open(CACHE_NAME);
            return await cache.match(OFFLINE_ICON) ?? Response.error();
        }));
    }
});

self.addEventListener('push', event => {
    let alert;
    try {
        alert = event.data?.json();
    } catch {
        return;
    }
    if (!Number.isInteger(alert?.id)) return;

    event.waitUntil(self.registration.showNotification('Peringatan AquaCrab', {
        body: 'Buka AquaCrab untuk melihat detail.',
        icon: OFFLINE_ICON,
        tag: 'aquacrab-alert-' + alert.id,
        silent: alert.silent === true,
        renotify: alert.silent !== true,
    }));
});

self.addEventListener('notificationclick', event => {
    event.notification.close();
    event.waitUntil(self.clients.openWindow('/notifikasi-wadah'));
});
