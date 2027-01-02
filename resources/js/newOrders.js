import { onBeforeUnmount, ref } from 'vue';
import { alarm, hear, isRinging } from './alarm';
import api from './api';
import { awaitNews, noteChange, untouched } from './live';
import { ringsItself } from './phoneApp';
import { heardBy, push, register } from './push';

/** Website orders that nobody has accepted yet. */
export const waiting = ref(0);

let every = 30000; // as the server says: seldom when it tells this browser by itself, and at night

export async function checkOrders() {
    // A missed check is not worth an error message: the next one comes soon.
    const now = await api.get('admin/orders/waiting', { push: push.hash }).catch(() => null);
    if (!now) return false;
    every = (now.every ?? 30) * 1000;
    push.works = now.pushed;
    if (push.hash && !now.pushed) register(true);
    hear(now.recent);
    waiting.value = now.count;
    noteChange(now.stamp);
    return true;
}

/** Only when «live» says that something happened to the orders is the server itself asked, and now and then to keep the login. */
const AT_LEAST = 10 * 60000;
let known = null; // the stamp of the orders that were looked at last
let at = 0;
async function told({ orders }) {
    if (orders === known && Date.now() - at < AT_LEAST) return;
    if (await checkOrders()) [known, at] = [orders, Date.now()];
}

/**
 * For how long a page that nobody touches still asks, where the server cannot tell it: a forgotten page must not keep the
 * server awake day and night. The app and Telegram ring anyway; the page says so (OrderAlarm.vue).
 */
const FORGOTTEN = 30 * 60000;
function pace() {
    if (ringsItself || !alarm.sound) return Infinity; // the app is told, or nobody wants to hear it
    return push.works || untouched() < FORGOTTEN ? every : Infinity;
}

// From the app: something is new.
window.muoyNews = () => { if (!document.hidden) checkOrders(); };

/** For a page that shows or rings for new orders while it is open. */
export function useNewOrders() {
    const leave = awaitNews({ told, pace });
    if (!ringsItself) heardBy(checkOrders);
    const quick = setInterval(() => { if (isRinging()) checkOrders(); }, 3000); // someone may answer on another device
    onBeforeUnmount(() => {
        leave();
        clearInterval(quick);
    });
    return waiting;
}
