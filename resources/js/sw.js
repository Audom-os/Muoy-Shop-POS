/*
 * Lets the shop's own pages (/admin) open at once, also without Internet. VERSION and FILES are written above this by
 * App\Http\Controllers\ServiceWorkerController. What the pages show comes from the API and is kept by resources/js/kept.js.
 */
const APP = `muoy-app-${VERSION}`;
const SHELL = '/admin'; // the same page for every address below it

async function install() {
    const cache = await caches.open(APP);
    await Promise.all(FILES.map(async (url) => {
        if (await cache.match(url)) return; // from an attempt that was cut off
        // A built file has a new name when it changes, so most of them are here already after an update.
        const answer = (url.startsWith('/build/') && await caches.match(url)) || await fetch(url, { cache: 'no-cache' });
        if (!answer.ok) throw new Error(`${url}: ${answer.status}`);
        await cache.put(url, answer);
    }));
    // Last, so that a version with its page is complete. During an update the server may still answer with the old page.
    const page = await fetch(SHELL, { cache: 'no-store' });
    const text = await page.text();
    if (!page.ok || !text.includes(`content="${VERSION}"`)) throw new Error('another version is online');
    await cache.put(SHELL, new Response(text, { headers: { 'Content-Type': 'text/html; charset=utf-8' } }));
}

/** An open page may still need files of the version before this one. */
async function tidy() {
    const versions = (await caches.keys()).filter((name) => name.startsWith('muoy-app-') && name !== APP);
    await Promise.all([...versions.slice(0, -1), 'muoy-photos'].map((name) => caches.delete(name))); // photos were kept here once
    await self.clients.claim();
}

/** While the code is being worked on nothing is kept. */
async function leave() {
    await Promise.all((await caches.keys()).filter((name) => name.startsWith('muoy-')).map((name) => caches.delete(name)));
    await self.registration.unregister();
}

self.addEventListener('install', (event) => event.waitUntil((VERSION === 'dev' ? Promise.resolve() : install()).then(() => self.skipWaiting())));
self.addEventListener('activate', (event) => event.waitUntil(VERSION === 'dev' ? leave() : tidy()));
self.addEventListener('message', (event) => { if (event.data === 'version') event.ports[0].postMessage(VERSION); });

// The server sends an empty message when a customer has ordered (App\Support\Push), also while no page is open.
const open = async () => (await self.clients.matchAll({ type: 'window', includeUncontrolled: true })).filter((page) => new URL(page.url).pathname.startsWith('/admin'));
self.addEventListener('push', (event) => event.waitUntil((async () => {
    const pages = await open();
    for (const page of pages) page.postMessage('order'); // they fetch it, and ring
    if (pages.some((page) => page.visibilityState === 'visible')) return;
    await self.registration.showNotification('មាន Order ថ្មី', { body: 'Muoy Shop', icon: '/images/favicon.png', tag: 'order', renotify: true, requireInteraction: true });
})()));
self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    event.waitUntil(open().then((pages) => (pages.length ? pages[0].focus() : self.clients.openWindow('/admin/orders?status=new'))));
});

async function shell(request) {
    return await (await caches.open(APP)).match(SHELL) ?? fetch(request);
}

async function kept(request) {
    const found = await caches.match(request, { ignoreVary: true });
    if (found) return found;
    const answer = await fetch(request);
    if (answer.status === 200) {
        const copy = answer.clone();
        caches.open(APP).then((cache) => cache.put(request, copy)).catch(() => {}); // a full disk must not break the page
    }
    return answer;
}

// Photos do not pass through here: that took a lot of memory, and a second copy of each on the phone. The browser keeps
// them by itself (PhotoController says for how long), also without Internet, and makes room when it needs some.
self.addEventListener('fetch', (event) => {
    const { request } = event;
    const url = new URL(request.url);
    if (VERSION === 'dev' || request.method !== 'GET' || url.origin !== location.origin) return;
    if (request.mode === 'navigate') {
        if (/^\/admin(\/|$)/.test(url.pathname)) event.respondWith(shell(request));
    } else if (/^\/(build\/assets|images)\//.test(url.pathname)) event.respondWith(kept(request));
});
