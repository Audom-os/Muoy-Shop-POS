import { computed, reactive, ref, watch } from 'vue';
import { freePieces } from './promo';

/** Lives outside the page and in the tab's own storage, so the cart survives other admin pages and a reload. */
const CART = 'muoy-pos-cart';
const EMPTY = { items: [], extra: '', customer: null }; // extra: % off, typed in at the till
function open() {
    try {
        const saved = JSON.parse(sessionStorage.getItem(CART));
        return Array.isArray(saved?.items) ? saved : {};
    } catch {
        return {};
    }
}
export const cart = reactive({ ...EMPTY, ...open() });
watch(cart, () => {
    try { sessionStorage.setItem(CART, JSON.stringify(cart)); } catch { /* it lasts until the page is closed */ }
}, { flush: 'sync' });

const cents = (n) => Math.round((Number(n) || 0) * 100);

/** What the promotions make free in the cart now. */
export const promo = computed(() => freePieces(cart.items));
export const lineTotal = (item, free = promo.value.free) => (cents(item.price) * (item.quantity - (free.get(item.id) ?? 0))) / 100;
export const count = computed(() => cart.items.reduce((n, i) => n + i.quantity, 0));
export const subtotal = computed(() => cart.items.reduce((sum, i) => sum + cents(lineTotal(i)), 0) / 100);
/** A percentage off the goods. Items on a promotion are not discounted a second time. */
const percentOff = (items, percent, free) => Math.round(items.filter((i) => !i.promo).reduce((sum, i) => sum + cents(lineTotal(i, free)), 0) * (Number(percent) || 0) / 100) / 100;
export const customerDiscount = computed(() => percentOff(cart.items, cart.customer?.discount, promo.value.free));
export const extraDiscount = computed(() => percentOff(cart.items, cart.extra, promo.value.free));
export const discountOk = computed(() => Number(cart.extra) >= 0 && Number(cart.extra) + (cart.customer?.discount ?? 0) <= 100);
export const discount = computed(() => (cents(customerDiscount.value) + cents(extraDiscount.value)) / 100);
export const total = computed(() => (cents(subtotal.value) - cents(discount.value)) / 100);

/** Carts put aside while their customers fetch something more. Kept by this browser, so a refresh does not lose them. */
const STORE = 'muoy-pos-drafts';
function stored() {
    try {
        const list = JSON.parse(localStorage.getItem(STORE));
        return Array.isArray(list) ? list : [];
    } catch {
        return [];
    }
}
export const drafts = ref(stored());
window.addEventListener('storage', (e) => { if (e.key === STORE || e.key === null) drafts.value = stored(); });

function keep(list) {
    drafts.value = list;
    try { localStorage.setItem(STORE, JSON.stringify(list)); } catch { /* they last until the page is closed */ }
}

export function draftTotal(draft) {
    const { free } = freePieces(draft.items);
    return (draft.items.reduce((sum, i) => sum + cents(lineTotal(i, free)), 0) - cents(percentOff(draft.items, draft.customer?.discount, free)) - cents(percentOff(draft.items, draft.extra, free))) / 100;
}

export function holdCart() {
    if (!cart.items.length) return;
    const { items, extra, customer } = JSON.parse(JSON.stringify(cart));
    keep([{ id: Date.now(), at: new Date().toISOString(), items, extra, customer }, ...drafts.value]);
    clearCart();
}

export const dropDraft = (draft) => keep(drafts.value.filter((d) => d.id !== draft.id));

/** Brings a draft back. A cart that is still open becomes a draft itself. */
export function openDraft(draft) {
    dropDraft(draft);
    holdCart();
    Object.assign(cart, { items: draft.items, extra: draft.extra ?? '', customer: draft.customer });
}

export const inCart = (id) => cart.items.find((i) => i.id === id);

export function addToCart(product) {
    const item = inCart(product.id);
    if (item) {
        item.stock = product.stock;
        item.quantity++;
    } else {
        cart.items.push({ id: product.id, name: product.name, price: product.selling_price, stock: product.stock, quantity: 1, promo: product.promotion?.is_active ? product.promotion : null, family: product.group_id ?? product.id });
    }
}

export function changeQuantity(item, by) {
    item.quantity += by;
    if (item.quantity < 1) cart.items.splice(cart.items.indexOf(item), 1);
}

export function clearCart() {
    cart.items = [];
    cart.extra = '';
    cart.customer = null;
}
