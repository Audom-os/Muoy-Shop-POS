import { onBeforeUnmount, ref } from 'vue';
import { alarm, hear, isRinging } from './alarm';
import api from './api';
import { noteStamp } from './live';
import { ringsItself } from './phoneApp';

/** Website orders that nobody has accepted yet. */
export const waiting = ref(0);

export async function checkOrders() {
    // A missed check is not worth an error message: the next one comes soon.
    const now = await api.get('admin/orders/waiting').catch(() => null);
    if (!now) return;
    noteStamp('admin', now.stamp);
    hear(now.recent);
    waiting.value = now.count;
}

/** Looks for anything new three times a minute while a page that uses it is open and in view, or has to ring. */
export function useNewOrders() {
    const look = () => { if (document.visibilityState === 'visible' || (alarm.sound && !ringsItself)) checkOrders(); };
    look();
    const timer = setInterval(look, 20000);
    const quick = setInterval(() => { if (isRinging()) checkOrders(); }, 3000); // someone may answer on another device
    document.addEventListener('visibilitychange', look);
    onBeforeUnmount(() => {
        clearInterval(timer);
        clearInterval(quick);
        document.removeEventListener('visibilitychange', look);
    });
    return waiting;
}
