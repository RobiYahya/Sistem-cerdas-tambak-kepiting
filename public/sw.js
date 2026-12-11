const CACHE_NAME = 'aquacrab-pwa-v2.6';
const STATIC_ASSETS = [
    '/offline.html',
    '/manifest.json',
    '/css/app.css',
    '/css/aquacrab.css',
    '/css/figma-pages.css',
    '/css/login.css',
    '/css/inferensi-fuzzy.css',
    '/js/dashboard.js',
    '/js/kontrol-aktuator.js',
    '/js/riwayat-sensor.js',
    '/js/login.js',
    '/icons/icon-192.png',
    '/icons/icon-512.png',
    '/icons/apple-touch-icon.png',
];

self.addEventListener('install', function (event) {
    event.waitUntil(
        caches.open(CACHE_NAME).then(function (cache) {
            return cache.addAll(STATIC_ASSETS);
        }).catch(function () {})
    );
    self.skipWaiting();
});

self.addEventListener('activate', function (event) {
    event.waitUntil(
        caches.keys().then(function (keys) {
            return Promise.all(
                keys.filter(function (k) { return k !== CACHE_NAME; })
                    .map(function (k) { return caches.delete(k); })
            );
        }).then(function () {
            return self.clients.claim();
        })
    );
});

self.addEventListener('fetch', function (event) {
    const req = event.request;
    if (req.method !== 'GET') return;

    const url = new URL(req.url);
    if (url.origin !== self.location.origin) return;

    // Navigasi halaman HTML: Network-First agar data telemetri & CSRF token selalu segar
    if (req.mode === 'navigate' || (req.headers.get('accept') || '').includes('text/html')) {
    event.respondWith(
        fetch(req).catch(function () { return caches.match('/offline.html'); })
    );
    return;
}
    

    // Aset statis lokal (CSS, JS, Ikon): Stale-While-Revalidate untuk kecepatan instan di HP
    event.respondWith(
        caches.match(req).then(function (cached) {
            const networkFetch = fetch(req).then(function (resp) {
                if (resp && resp.status === 200) {
                    const clone = resp.clone();
                    caches.open(CACHE_NAME).then(function (c) { c.put(req, clone); });
                }
                return resp;
            }).catch(function () { return cached; });

            return cached || networkFetch;
        })
    );
});
