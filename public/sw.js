/**
 * Keeps Mishwar working without internet. Pages ask for this file with the deployment they come from, so after each
 * deployment a phone saves everything again.
 */
const APP_CACHE = `mishwar-${new URL(self.location).searchParams.get('v')}`;

const DAY = 24 * 60 * 60 * 1000;
const SAVED_AT = 'x-saved-at';

// These outlive a deployment. A map picture is about 20 KB, so 500 of them take about 10 MB.
const MAP_TILES = { name: 'mishwar-map-tiles-v1', limit: 500, maxAge: 30 * DAY };
const CAR_PHOTOS = { name: 'mishwar-photos-v1', limit: 100, maxAge: Infinity };

// The copy that opens for each address while there is no connection. Every other address says that it needs the internet.
const SAVED_PAGES = {
    '/': '/offline/home',
    '/rides': '/offline/home',
    '/plan': '/offline/plan',
    '/bookings': '/offline/bookings',
};
const NEEDS_INTERNET = '/offline/other';

const EXTRAS = ['/api/gazetteer', '/manifest.json', '/favicon.svg', '/images/sample-ajala.svg', '/images/sample-car.svg'];

/**
 * Saves the pages together with the styles and scripts they name. If any of those fails, nothing changes: the phone keeps
 * the version it has and tries again on the next visit. The map, the font and the extras may be missing.
 */
async function saveApp() {
    const cache = await caches.open(APP_CACHE);
    const pages = [...new Set([...Object.values(SAVED_PAGES), NEEDS_INTERNET])];
    const needed = new Set((await Promise.all(pages.map((page) => savePage(cache, page)))).flat());
    await Promise.all([...needed].map((file) => saveFile(cache, file)));

    const others = [...EXTRAS, ...await builtFiles()].filter((file) => !needed.has(file));
    await Promise.all(others.map((file) => saveFile(cache, file).catch(() => {})));
}

/**
 * Asked for as a guest, so a saved page never holds the name of the person who was signed in. Phones are shared.
 */
async function savePage(cache, address) {
    const page = await fetch(new Request(address, { credentials: 'omit' }));
    if (!page.ok) {
        throw new Error(`Page ${address} not saved: ${page.status}`);
    }

    const files = (await page.clone().text()).match(/\/(?:build\/assets|js)\/[\w.-]+/g) ?? [];
    await cache.put(address, page);

    return files;
}

async function saveFile(cache, address) {
    // A built file gets a new name when it changes, so the copy of an older version is as good as a new one
    const saved = address.startsWith('/build/') ? await caches.match(address) : undefined;

    return saved ? cache.put(address, saved) : cache.add(address);
}

async function builtFiles() {
    try {
        const manifest = await (await fetch('/build/manifest.json')).json();

        return [...new Set(Object.values(manifest).flatMap(({ file, css = [], assets = [] }) => [file, ...css, ...assets]))]
            .map((file) => `/build/${file}`);
    } catch {
        return [];
    }
}

/**
 * Answers with the copy on the phone, and downloads a new one only when there is none or it is too old. An old copy is
 * still better than nothing when there is no connection.
 */
async function keepOnPhone(event, { name, limit, maxAge }) {
    const cache = await caches.open(name);
    const saved = await cache.match(event.request);
    if (saved && Date.now() - Number(saved.headers.get(SAVED_AT)) < maxAge) {
        return saved;
    }

    try {
        const response = await fetch(event.request);
        if (response.ok) {
            event.waitUntil(keep(cache, event.request, response.clone(), limit).catch(() => {}));
        }

        return response.ok ? response : saved ?? response;
    } catch {
        return saved ?? Response.error();
    }
}

async function keep(cache, request, response, limit) {
    await cache.put(request, new Response(await response.blob(), {
        headers: { 'Content-Type': response.headers.get('Content-Type') ?? '', [SAVED_AT]: String(Date.now()) },
    }));

    // The browser lists them in the order in which they were saved
    const kept = await cache.keys();
    await Promise.all(kept.slice(0, Math.max(0, kept.length - limit)).map((oldest) => cache.delete(oldest)));
}

async function builtFile(event) {
    const saved = await caches.match(event.request);
    if (saved) {
        return saved;
    }

    const response = await fetch(event.request);
    if (response.ok) {
        const copy = response.clone();
        event.waitUntil(caches.open(APP_CACHE).then((cache) => cache.put(event.request, copy)).catch(() => {}));
    }

    return response;
}

async function savedNowNewerNextTime(event) {
    const cache = await caches.open(APP_CACHE);
    const saved = await cache.match(event.request);
    const download = fetch(event.request).then(async (response) => {
        if (response.ok) {
            await cache.put(event.request, response.clone());
        }

        return response;
    });

    if (!saved) {
        return download;
    }
    event.waitUntil(download.catch(() => {}));

    return saved;
}

async function serverOrSavedFile(request) {
    try {
        return await fetch(request);
    } catch {
        return await (await caches.open(APP_CACHE)).match(request) ?? Response.error();
    }
}

async function serverOrSavedPage(request) {
    try {
        return await fetch(request);
    } catch {
        const text = { 'Content-Type': 'text/plain; charset=utf-8' };

        // A form that was never sent (signing out, for example) must not look as if it worked
        if (request.method !== 'GET') {
            return new Response('لم يُرسل طلبك لأن الاتصال مقطوع. ارجع وحاول مرة أخرى.', { status: 503, headers: text });
        }

        const cache = await caches.open(APP_CACHE);

        return await cache.match(SAVED_PAGES[new URL(request.url).pathname] ?? NEEDS_INTERNET)
            ?? new Response('لا يوجد إنترنت الآن. حاول مرة أخرى عند عودة الاتصال.', { status: 503, headers: text });
    }
}

self.addEventListener('install', (event) => {
    event.waitUntil(saveApp());
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    const current = [APP_CACHE, MAP_TILES.name, CAR_PHOTOS.name];

    event.waitUntil(caches.keys().then((names) => Promise.all(
        names.filter((name) => !current.includes(name)).map((name) => caches.delete(name)),
    )));
    self.clients.claim();
});

self.addEventListener('fetch', (event) => {
    const { request } = event;
    const { hostname, origin, pathname } = new URL(request.url);

    if (request.mode === 'navigate') {
        event.respondWith(serverOrSavedPage(request));
    } else if (request.method !== 'GET') {
        return;
    } else if (hostname === 'tile.openstreetmap.org') {
        event.respondWith(keepOnPhone(event, MAP_TILES));
    } else if (origin !== self.location.origin) {
        return;
    } else if (pathname.startsWith('/photos/')) {
        event.respondWith(keepOnPhone(event, CAR_PHOTOS));
    } else if (pathname.startsWith('/build/assets/')) {
        event.respondWith(builtFile(event));
    } else if (pathname === '/api/gazetteer' || pathname.startsWith('/images/')) {
        event.respondWith(savedNowNewerNextTime(event));
    } else if (pathname.startsWith('/js/') || EXTRAS.includes(pathname)) {
        event.respondWith(serverOrSavedFile(request));
    }
});

// Sent by our server, also while the app is closed. A phone takes the permission back when nothing is shown.
self.addEventListener('push', (event) => {
    const { title, ...options } = event.data.json();

    event.waitUntil(self.registration.showNotification(title, options));
});

// Someone tapped an alert. Its page may already be open, perhaps with something half written, so that one comes first.
self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    const page = new URL(event.notification.data?.url ?? '/', self.location.origin).href;
    event.waitUntil(self.clients.matchAll({ type: 'window' }).then((windows) => {
        const open = windows.find(({ url }) => url === page);

        return open ? open.focus() : self.clients.openWindow(page);
    }));
});
