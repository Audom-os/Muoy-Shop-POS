import { onBeforeUnmount, ref } from 'vue';
import { alarm, hear, isRinging } from './alarm';
import api from './api';
import { awaitNews } from './live';
import { ringsItself } from './phoneApp';

/** Website orders that nobody has accepted yet. */
export const waiting = ref(0);

export async function checkOrders() {
    // A missed check is not worth an error message: the next one comes soon.
    const now = await api.get('admin/orders/waiting').catch(() => null);
    if (!now) return false;
    hear(now.recent);
    waiting.value = now.count;
    return true;
}

/**
 * «live» is asked three times a minute and comes from the CDN, which costs the server nothing. Only when it says that
 * something happened to the orders is the server itself asked, and now and then to keep the login.
 */
const AT_LEAST = 10 * 60000;
let known = null; // the stamp of the orders that were looked at last
let at = 0;
async function told({ orders }) {
    if (orders === known && Date.now() - at < AT_LEAST) return;
    if (await checkOrders()) [known, at] = [orders, Date.now()];
}

/** For a page that shows or rings for new orders while it is open. */
export function useNewOrders() {
    const leave = awaitNews({ told, always: () => alarm.sound && !ringsItself });
    const quick = setInterval(() => { if (isRinging()) checkOrders(); }, 3000); // someone may answer on another device
    onBeforeUnmount(() => {
        leave();
        clearInterval(quick);
    });
    return waiting;
}
