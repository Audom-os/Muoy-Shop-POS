import { computed, reactive, ref, watch } from 'vue';
import { appVersion } from './phoneApp';
import { freePieces, priceItems } from './promo';

/** What a tap on a product does on this device: 'add' puts one piece in the cart, 'ask' opens a window with the number. */
const TAP = 'muoy-pos-tap';
function savedTap() {
    try { return localStorage.getItem(TAP) === 'ask' ? 'ask' : 'add'; } catch { return 'add'; }
}
export const tap = ref(savedTap());
watch(tap, (now) => {
    try { localStorage.setItem(TAP, now); } catch { /* it lasts until the page is closed */ }
});

/** Lives outside the page and in the tab's own storage, so the cart survives other admin pages and a reload. */
const CART = 'muoy-pos-cart';
// Android may close the page of the app to get memory, and with it a tab's own storage. A cart of another day is not meant any more.
const box = appVersion ? localStorage : sessionStorage;
const HALF_DAY = 12 * 3600000;
const EMPTY = { items: [], extra: '', unit: '%', customer: null }; // extra: the discount typed in at the till, in unit: % or $
function open() {
    try {
        const { at, ...saved } = JSON.parse(box.getItem(CART)) ?? {};
        return Array.isArray(saved.items) && Date.now() - at < HALF_DAY ? saved : {};
    } catch {
        return {};
    }
}
export const cart = reactive({ ...EMPTY, ...open() });
watch(cart, () => {
    try { box.setItem(CART, JSON.stringify({ ...cart, at: Date.now() })); } catch { /* it lasts until the page is closed */ }
}, { flush: 'sync' });

/** A customer with a discount of their own is chosen: promotions do not count then. */
export const ownDiscount = computed(() => cart.customer?.discount > 0);
const price = () => priceItems(cart.items, ownDiscount.value);
watch(ownDiscount, price, { immediate: true, flush: 'sync' });
/** What one piece costs the customer who is chosen now, before their discount. */
export const priceOf = (product) => (ownDiscount.value ? product.sale_price ?? product.price : product.selling_price);

const cents = (n) => Math.round((Number(n) || 0) * 100);

/** What the promotions make free in the cart now. */
export const promo = computed(() => freePieces(cart.items));
export const lineTotal = (item, free = promo.value.free) => (cents(item.price) * (item.quantity - (free.get(item.id) ?? 0))) / 100;
export const count = computed(() => cart.items.reduce((n, i) => n + i.quantity, 0));
/** What was taken off one line by hand. An item on a promotion is not discounted a second time. */
export function lineDiscount(item, free = promo.value.free) {
    const full = cents(lineTotal(item, free));
    if (item.promo || !(Number(item.off) > 0)) return 0;
    return Math.min(full, item.offUnit === '$' ? cents(item.off) : Math.round((full * Number(item.off)) / 100)) / 100;
}
export const lineOk = (item) => item.promo || !item.off || (Number(item.off) > 0 && (item.offUnit === '$' ? cents(item.off) <= cents(lineTotal(item)) : Number(item.off) <= 100));
/** The lines after their own discounts, then the customer's percentage, then what was typed in; `room` is the most that may be typed in as dollars. */
function sums({ items, extra, unit, customer }, free) {
    const net = (list) => list.reduce((sum, i) => sum + cents(lineTotal(i, free)) - cents(lineDiscount(i, free)), 0);
    const base = net(items.filter((i) => !i.promo));
    const percent = (n) => Math.round((base * (Number(n) || 0)) / 100);
    const goods = net(items);
    const own = percent(customer?.discount);
    const room = Math.max(0, base - own);
    const more = unit === '$' ? Math.min(cents(extra), room) : percent(extra);
    return { goods: goods / 100, lines: items.reduce((sum, i) => sum + cents(lineDiscount(i, free)), 0) / 100, own: own / 100, extra: more / 100, room: room / 100, total: (goods - own - more) / 100 };
}
const now = computed(() => sums(cart, promo.value.free));
export const subtotal = computed(() => now.value.goods);
export const linesDiscount = computed(() => now.value.lines);
export const customerDiscount = computed(() => now.value.own);
export const extraDiscount = computed(() => now.value.extra);
export const discountRoom = computed(() => now.value.room);
export const extraOk = computed(() => Number(cart.extra) >= 0 && (cart.unit === '$' ? cents(cart.extra) <= cents(now.value.room) : Number(cart.extra) + (cart.customer?.discount ?? 0) <= 100));
export const discountOk = computed(() => extraOk.value && cart.items.every(lineOk));
export const discount = computed(() => (cents(now.value.lines) + cents(now.value.own) + cents(now.value.extra)) / 100);
export const total = computed(() => now.value.total);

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

export const draftTotal = (draft) => sums(draft, freePieces(draft.items).free).total;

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
    price();
}

export const inCart = (id) => cart.items.find((i) => i.id === id);

export function addToCart(product) {
    const item = inCart(product.id);
    if (item) {
        item.stock = product.stock;
        item.category = product.category?.id;
        item.quantity++;
    } else {
        // The colours of one item stay together.
        const family = product.group_id ?? product.id;
        const last = cart.items.findLastIndex((i) => i.family === family);
        cart.items.splice(last < 0 ? cart.items.length : last + 1, 0, { id: product.id, name: product.name, selling: product.selling_price, usual: product.sale_price ?? product.price, image: product.images?.[0] ?? null, icon: product.category?.icon, category: product.category?.id, stock: product.stock, quantity: 1, offer: product.promotion?.is_active ? product.promotion : null, family });
        price();
    }
}

/** Exactly this many pieces with this discount; none takes the item out of the cart. */
export function setQuantity(product, quantity, off = {}) {
    if (quantity > 0 && !inCart(product.id)) addToCart(product);
    const item = inCart(product.id);
    if (!item) return;
    Object.assign(item, off);
    changeQuantity(item, quantity - item.quantity);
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
