import { computed, reactive, ref, watch } from 'vue';
import { freePieces } from './promo';

/** Lives outside the page and in the tab's own storage, so the cart survives other admin pages and a reload. */
const CART = 'muoy-pos-cart';
const EMPTY = { items: [], extra: '', unit: '%', customer: null }; // extra: the discount typed in at the till, in unit: % or $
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
/** Not discounted: items on a promotion (never a second time) and those marked so in the cart. */
export const fullPrice = (item) => Boolean(item.promo || item.fixed);
/** The customer's own percentage first, then what was typed in; `room` is the most that may be typed in as dollars. */
function discounts({ items, extra, unit, customer }, free) {
    const base = items.filter((i) => !fullPrice(i)).reduce((sum, i) => sum + cents(lineTotal(i, free)), 0);
    const percent = (n) => Math.round((base * (Number(n) || 0)) / 100);
    const own = percent(customer?.discount);
    const room = Math.max(0, base - own);
    return { own: own / 100, extra: (unit === '$' ? Math.min(cents(extra), room) : percent(extra)) / 100, room: room / 100 };
}
const off = computed(() => discounts(cart, promo.value.free));
export const customerDiscount = computed(() => off.value.own);
export const extraDiscount = computed(() => off.value.extra);
export const discountRoom = computed(() => off.value.room);
export const discountOk = computed(() => Number(cart.extra) >= 0 && (cart.unit === '$' ? cents(cart.extra) <= cents(off.value.room) : Number(cart.extra) + (cart.customer?.discount ?? 0) <= 100));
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
    const { own, extra } = discounts(draft, free);
    return (draft.items.reduce((sum, i) => sum + cents(lineTotal(i, free)), 0) - cents(own) - cents(extra)) / 100;
}

export function holdCart() {
    if (!cart.items.length) return;
    const { items, extra, unit, customer } = JSON.parse(JSON.stringify(cart));
    keep([{ id: Date.now(), at: new Date().toISOString(), items, extra, unit, customer }, ...drafts.value]);
    clearCart();
}

export const dropDraft = (draft) => keep(drafts.value.filter((d) => d.id !== draft.id));

/** Brings a draft back. A cart that is still open becomes a draft itself. */
export function openDraft(draft) {
    dropDraft(draft);
    holdCart();
    Object.assign(cart, { items: draft.items, extra: draft.extra ?? '', unit: draft.unit ?? '%', customer: draft.customer });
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
    cart.unit = '%';
    cart.customer = null;
}
