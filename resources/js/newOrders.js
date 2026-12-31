import { onBeforeUnmount, ref } from 'vue';
import api from './api';
import { noteStamp } from './live';
import { toast } from './store';

/** Website orders that nobody has accepted yet. */
export const waiting = ref(0);
let known = null;

export async function checkOrders() {
    // A missed check is not worth an error message: the next one comes soon.
    const now = await api.get('admin/orders/waiting').catch(() => null);
    if (!now) return;
    noteStamp('admin', now.stamp);
    const { count } = now;
    if (known !== null && count > known) toast('មានការបញ្ជាទិញថ្មីពី Website');
    known = count;
    waiting.value = count;
}

/** Looks for anything new three times a minute while a page that uses it is open and in view. */
export function useNewOrders() {
    const look = () => { if (document.visibilityState === 'visible') checkOrders(); };
    look();
    const timer = setInterval(look, 20000);
    document.addEventListener('visibilitychange', look);
    onBeforeUnmount(() => {
        clearInterval(timer);
        document.removeEventListener('visibilitychange', look);
    });
    return waiting;
}
