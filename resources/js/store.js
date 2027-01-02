import { computed, reactive, ref, watch } from 'vue';
import api, { signedOut } from './api';
import { recall, remember } from './kept';

/** Shop name, contacts and categories, shared by the website and the admin area. */
export const shop = reactive({ settings: {}, categories: [], ready: false });

function showShop(data) {
    shop.settings = data.settings;
    shop.categories = data.categories;
    shop.ready = true;
}

/** In the shop's own area what this device knows is shown first; it does without an answer when there is no Internet. */
export async function loadShop() {
    const known = auth.user && !shop.ready && await recall('shop');
    if (known && !shop.ready) showShop(known);
    try {
        const data = await api.get(auth.user ? 'admin/shop' : 'shop'); // customers get it from the CDN, some minutes old
        showShop(data);
        if (auth.user) remember('shop', data);
    } catch (e) {
        if (!known) throw e;
    }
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

// The account is remembered, so the POS opens at once and also without Internet. The password is not.
const USER = 'muoy-user';
function knownUser() {
    try { return JSON.parse(localStorage.getItem(USER)); } catch { return null; }
}
watch(() => auth.user, (user) => {
    try {
        if (user) localStorage.setItem(USER, JSON.stringify(user));
        else localStorage.removeItem(USER);
    } catch { /* then the server is asked each time */ }
}, { deep: true, flush: 'sync' });

/** Who is signed in. A remembered account opens the page; the server is asked meanwhile and still has the last word. */
export async function checkUser() {
    if (auth.checked) return auth.user;
    const answer = api.get('me', null, { timeout: 20000 }).then(({ user }) => {
        auth.checked = true;
        if (!user && auth.user) signedOut();
        else auth.user = user;
    });
    const known = knownUser();
    if (known?.id) {
        auth.user = known;
        auth.checked = true;
        answer.catch(() => {});
    } else await answer;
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
