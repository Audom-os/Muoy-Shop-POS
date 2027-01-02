import { reactive } from 'vue';
import api from './api';

/** The server tells this browser about a new order, even while no page is open. sw.js receives it. The app has its own way (Push.kt). */
const KEY = 'muoy-push';
const LATER = 'muoy-push-later';
const store = (key, value) => { try { value ? localStorage.setItem(key, JSON.stringify(value)) : localStorage.removeItem(key); } catch { /* private window: again on the next visit */ } };
const read = (key) => { try { return JSON.parse(localStorage.getItem(key)); } catch { return null; } };
const able = !window.MuoyApp && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window; // an iPhone only for pages on its home screen
const allowed = () => able && Notification.permission === 'granted';

/** hash: the name the server gave this browser. works: the server said that it will tell us. ask: show the question. */
export const push = reactive({ hash: allowed() ? read(KEY)?.hash ?? null : null, works: false, ask: false, refused: able && Notification.permission === 'denied' });

const bytes = (base64) => Uint8Array.from(atob(base64.replace(/-/g, '+').replace(/_/g, '/')), (c) => c.charCodeAt(0));
const same = (a, b) => a && new Uint8Array(a).every((n, i) => n === b[i]);

let tried = 0;
/** again: the server does not know this browser (any more). */
export async function register(again = false) {
    if (!allowed() || (again && Date.now() - tried < 3600000)) return;
    if (again) tried = Date.now();
    try {
        const worker = await navigator.serviceWorker.getRegistration('/admin'); // live.js brings it
        if (!worker?.active) return;
        let subscription = await worker.pushManager.getSubscription();
        const kept = read(KEY);
        if (!again && subscription && kept?.address === subscription.endpoint) return void (push.hash = kept.hash);
        push.hash = null;
        const key = (await api.get('admin/push')).web;
        if (!key) return;
        if (subscription && !same(subscription.options.applicationServerKey, bytes(key))) {
            await subscription.unsubscribe();
            subscription = null;
        }
        subscription ??= await worker.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: bytes(key) });
        push.hash = (await api.post('admin/push', { kind: 'web', address: subscription.endpoint })).hash;
        store(KEY, { address: subscription.endpoint, hash: push.hash });
    } catch { /* a browser without a push service: the page goes on asking */ }
}

let heard = false;
/** Calls check() when the server tells of an order. */
export async function heardBy(check) {
    if (!able || heard) return;
    heard = true;
    navigator.serviceWorker.addEventListener('message', (event) => { if (event.data === 'order') check(); });
    push.ask = Notification.permission === 'default' && Date.now() - (read(LATER) ?? 0) > 7 * 86400000;
    // The first time the worker arrives some seconds after the page.
    navigator.serviceWorker.addEventListener('controllerchange', () => { if (!push.hash) join(check); });
    await join(check);
}
async function join(check) {
    const before = push.hash;
    await register();
    if (push.hash && push.hash !== before) check(); // to learn that it need not ask any more
}

/** Browsers show their own question only after a touch. */
export async function allow(check) {
    push.ask = false;
    push.refused = await Notification.requestPermission() === 'denied';
    await join(check);
}
export function later() {
    push.ask = false;
    store(LATER, Date.now());
}

/** Before signing out: this browser hears nothing more. */
export async function stopPush() {
    const kept = read(KEY);
    store(KEY, null);
    push.hash = null;
    if (!kept) return;
    await api.delete('admin/push', { address: kept.address }).catch(() => {});
    await navigator.serviceWorker?.getRegistration('/admin').then((r) => r?.pushManager.getSubscription()).then((s) => s?.unsubscribe()).catch(() => {});
}
