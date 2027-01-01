import { computed, reactive, ref } from 'vue';
import api from './api';

/** Shop name, contacts and categories, shared by the website and the admin area. */
export const shop = reactive({ settings: {}, categories: [], ready: false });

export async function loadShop() {
    const data = await api.get('shop');
    shop.settings = data.settings;
    shop.categories = data.categories;
    shop.ready = true;
}

/** The address box may hold a Google Maps link: a button on the website, and nothing to print on paper. */
export const mapLink = computed(() => (/^https:\/\/\S+$/.test(shop.settings.address ?? '') ? shop.settings.address : ''));
export const addressText = computed(() => (mapLink.value ? '' : shop.settings.address ?? ''));

export const auth = reactive({ user: null, checked: false });
export const isOwner = computed(() => auth.user?.role === 'owner');
/** Whether the signed-in account has one of these permissions. The server checks again. */
export const may = (...permissions) => isOwner.value || permissions.some((p) => auth.user?.permissions?.includes(p));
/** Pages say what they need in the router: meta.owner, or meta.needs with a list of permissions. */
export const mayOpen = ({ owner, needs }) => (owner ? isOwner.value : !needs || may(...needs));
/** Where an account starts: the cashier at the till. */
export const adminHome = () => ({ name: isOwner.value ? 'dashboard' : 'pos' });

export async function checkUser() {
    if (!auth.checked) {
        auth.user = (await api.get('me')).user;
        auth.checked = true;
    }
    return auth.user;
}

export const toasts = ref([]);
let nextId = 1;

export function toast(text, bad = false) {
    const id = nextId++;
    toasts.value.push({ id, text, bad });
    setTimeout(() => { toasts.value = toasts.value.filter((t) => t.id !== id); }, bad ? 6000 : 3000);
}

export const toastError = (error) => toast(error.message, true);
