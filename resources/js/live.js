import { reactive, ref, watch } from 'vue';
import api, { net } from './api';
import { loadShop, shop } from './store';

/**
 * Keeps open pages up to date, so nobody has to reload: new data is fetched quietly, and a new version of
 * the website is loaded when that disturbs nobody.
 */
const EVERY = 30000;
const IDLE = 20000; // nobody has touched the page for this long
const MARK = 'muoy-version';

const changes = reactive({ shop: 0, admin: 0 });
const seen = {};

/** The server's stamp for "shop" or "admin". A different one than before means that there is something new. */
export function noteStamp(area, stamp) {
    if (stamp && seen[area] && seen[area] !== stamp) changes[area]++;
    if (stamp) seen[area] = stamp;
}

/** For pages: calls refresh() when something changed, for as long as the page is open. */
export const onLive = (area, refresh) => watch(() => changes[area], refresh);

/** True while a page shows something that a reload would lose. */
export const holdPage = ref(false);

const mine = document.querySelector('meta[name=app-version]')?.content;
let waiting = null; // the newer version
let typed = false; // something was filled in on this page
let touched = Date.now();

const store = {
    get: () => { try { return sessionStorage.getItem(MARK); } catch { return waiting; } },
    set: (value) => { try { sessionStorage.setItem(MARK, value); } catch { /* then it is not tried at all, see get() */ } },
};

/** Loads the page again, once for each version: a server that still answers with the old one must not cause a loop. */
function renew(url) {
    if (!waiting || store.get() === waiting) return false;
    store.set(waiting);
    if (url) location.assign(url);
    else location.reload();
    return true;
}

const free = () => !typed && !holdPage.value && !document.querySelector('dialog[open]') && Date.now() - touched > IDLE;

/** Pages of the shop's own area open from this device (sw.js). Those of a new version must be here before a reload helps. */
const worker = navigator.serviceWorker;
const helps = Boolean(worker) && mine && mine !== 'dev';
async function arrived(version) {
    if (!worker?.controller) return true;
    worker.getRegistration('/admin').then((r) => r?.update()).catch(() => {});
    const { port1, port2 } = new MessageChannel();
    const here = await new Promise((resolve) => {
        port1.onmessage = (event) => resolve(event.data);
        setTimeout(resolve, 3000);
        worker.controller.postMessage('version', [port2]);
    });
    return here === version;
}

/** Called in the shop's own area. Waits a little: on a slow connection the page itself comes first. */
let keeping = false;
function keepPages() {
    if (!helps || keeping) return;
    keeping = true;
    setTimeout(() => {
        worker.register('/sw.js', { scope: '/admin', updateViaCache: 'none' }).catch(() => { keeping = false; });
        // What is kept is not thrown away when space gets short. Firefox would ask about it.
        if (!/Firefox/.test(navigator.userAgent)) navigator.storage?.persist?.().catch(() => {});
    }, 3000);
}

async function look() {
    if (document.visibilityState !== 'visible') return;
    const now = await api.get('live', null, { timeout: 10000 }).catch(() => null); // the next look comes soon
    if (!now) return;
    if (mine && now.app !== mine && await arrived(now.app)) waiting = now.app;
    if (free() && renew()) return;
    noteStamp('shop', now.shop);
}

export function startLive(router) {
    const touch = () => { touched = Date.now(); };
    for (const event of ['pointerdown', 'keydown', 'wheel', 'touchmove']) window.addEventListener(event, touch, { passive: true, capture: true });
    document.addEventListener('input', () => { typed = true; }, true);
    document.addEventListener('click', (e) => { if (e.target.closest?.('form, dialog')) typed = true; }, true);

    // Going to another page is the best moment for a new version. Not after ordering: Telegram opens from that page.
    router.beforeEach((to, from) => !(from.name && to.path !== from.path && to.name !== 'order-done' && !holdPage.value && renew(to.fullPath)));
    router.afterEach((to, from) => {
        if (to.path !== from.path) typed = false;
        if (to.meta.auth) keepPages();
    });
    // The files of an old version are gone after an update. Then the page can only be opened anew.
    const lost = (url) => {
        if (!navigator.onLine) return; // then nothing is gone, and a reload would only lose the page
        waiting ??= `lost-${mine}`;
        renew(url);
    };
    router.onError((error, to) => { if (/dynamically imported module|importing a module|preload/i.test(error.message)) lost(to.fullPath); });
    window.addEventListener('vite:preloadError', () => setTimeout(lost, 500));

    onLive('shop', () => { if (shop.ready) loadShop().catch(() => {}); });
    look();
    setInterval(look, EVERY);
    setInterval(() => { if (!net.online) look(); }, 8000);
    document.addEventListener('visibilitychange', look);
    window.addEventListener('online', look);
    worker?.addEventListener('controllerchange', look);
    watch(() => net.online, (on) => {
        if (!on) return;
        changes.shop++;
        changes.admin++;
    });
}
