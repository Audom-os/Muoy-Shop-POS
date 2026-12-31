import { reactive, ref, watch } from 'vue';
import api from './api';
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

async function look() {
    if (document.visibilityState !== 'visible') return;
    const now = await api.get('live').catch(() => null); // the next look comes soon
    if (!now) return;
    if (mine && now.app !== mine) waiting = now.app;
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
    router.afterEach((to, from) => { if (to.path !== from.path) typed = false; });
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
    document.addEventListener('visibilitychange', look);
}
