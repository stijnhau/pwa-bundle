// Offline page, from stijnhau/pwa-bundle. It keeps the app installable and makes it fail nicely without
// a connection; it doesn't run the app offline. Pages always come from the server: a page kept on the
// device could be out of date, or show one user's data to the next. Only fingerprinted files, which
// never change once published, are kept.
const PWA_PREFIX = __CACHE_PREFIX__;
const PWA_OFFLINE = `${PWA_PREFIX}-offline-__VERSION__`;
const PWA_ASSETS = `${PWA_PREFIX}-assets`;
const PWA_OFFLINE_URL = __OFFLINE_URL__;
const PWA_OFFLINE_FILES = __OFFLINE_FILES__;
const PWA_ASSETS_PATH = __ASSETS_PATH__;
const PWA_MAX_ASSETS = __MAX_ASSETS__;

self.addEventListener('install', (event) => {
    event.waitUntil((async () => {
        // Without cookies: the offline page is the same for everyone and must not hold anyone's session.
        const fresh = (url) => new Request(url, { credentials: 'omit', cache: 'reload' });
        const page = await fetch(fresh(PWA_OFFLINE_URL));
        // A redirect is a login page, most likely; browsers refuse to show a redirected copy anyway.
        if (!page.ok || page.redirected) {
            throw new Error(`Offline page: HTTP ${page.status}${page.redirected ? `, redirected to ${page.url}` : ''}`);
        }
        const cache = await caches.open(PWA_OFFLINE);
        await cache.put(PWA_OFFLINE_URL, page);
        await cache.addAll(PWA_OFFLINE_FILES.map(fresh));
        // Nothing a running page relies on changes between versions, so take over straight away.
        await self.skipWaiting();
    })());
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        const names = await caches.keys();
        await Promise.all(names
            .filter((name) => name.startsWith(`${PWA_PREFIX}-`) && name !== PWA_OFFLINE && name !== PWA_ASSETS)
            .map((name) => caches.delete(name)));
        // Starts loading a page while the worker itself is still starting up.
        if (self.registration.navigationPreload) {
            await self.registration.navigationPreload.enable();
        }
        await self.clients.claim();
    })());
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    const url = new URL(request.url);
    if (request.method !== 'GET' || url.origin !== self.location.origin) {
        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(pwaPage(event));
    } else if (PWA_ASSETS_PATH && url.pathname.startsWith(PWA_ASSETS_PATH)) {
        event.respondWith(pwaAsset(event));
    } else if (PWA_OFFLINE_FILES.some((file) => new URL(file, self.location.href).href === url.href)) {
        // Not fingerprinted, so the kept copy may be out of date.
        event.respondWith(fetch(request).catch(async () => (await pwaKept(request)) || Response.error()));
    }
    // Everything else (API calls, live updates, uploads) goes straight to the network.
});

function pwaKept(request) {
    return caches.match(request, { cacheName: PWA_OFFLINE, ignoreVary: true });
}

/** Always the network; the offline page only when the network can't be reached at all. */
async function pwaPage(event) {
    try {
        return (await event.preloadResponse) || await fetch(event.request);
    } catch {
        return (await pwaKept(PWA_OFFLINE_URL)) || Response.error();
    }
}

/** The file's name carries its content's hash, so a kept copy is never out of date. */
async function pwaAsset(event) {
    const cache = await caches.open(PWA_ASSETS);
    const kept = (await cache.match(event.request)) || (await pwaKept(event.request));
    if (kept) {
        return kept;
    }
    const response = await fetch(event.request);
    // Not a 206: part of a file can't be kept.
    if (response.status === 200 && response.type === 'basic') {
        event.waitUntil(cache.put(event.request, response.clone()).then(() => pwaTrim(cache)));
    }

    return response;
}

/** Forgets the oldest files once there are too many: old versions pile up with every deploy. */
async function pwaTrim(cache) {
    const keys = await cache.keys();
    await Promise.all(keys.slice(0, Math.max(0, keys.length - PWA_MAX_ASSETS)).map((key) => cache.delete(key)));
}
