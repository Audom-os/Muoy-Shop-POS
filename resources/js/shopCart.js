import { computed, reactive, ref, watch } from 'vue';
import api from './api';
import { freePieces, priceItems } from './promo';

/** The customer's cart on the website. Kept in the browser, so it survives a reload. */
const KEY = 'muoy-cart';
export const MAX_LINES = 40;
export const MAX_QUANTITY = 50;

function saved() {
    try {
        const items = JSON.parse(localStorage.getItem(KEY));
        return Array.isArray(items) ? items.filter((i) => Number.isInteger(i?.id) && i.quantity >= 1) : [];
    } catch {
        return [];
    }
}

export const cart = reactive({ items: saved() });

watch(() => cart.items, (items) => {
    try {
        localStorage.setItem(KEY, JSON.stringify(items));
    } catch { /* Private browsing: the cart lasts until the page is closed. */ }
}, { deep: true });
// Another tab changed the cart.
window.addEventListener('storage', (e) => { if (e.key === KEY) cart.items = saved(); });

/** The discount the shop gave this customer, known once their name and phone number are typed in. Promotions do not count then. */
export const percent = ref(0);
const price = () => priceItems(cart.items, percent.value > 0);
watch(percent, price, { immediate: true, flush: 'sync' });

const cents = (n) => Math.round((Number(n) || 0) * 100);

/** What the promotions make free in the cart now. */
export const promo = computed(() => freePieces(cart.items));
export const lineTotal = (item) => (cents(item.price) * (item.quantity - (promo.value.free.get(item.id) ?? 0))) / 100;
export const count = computed(() => cart.items.reduce((n, i) => n + i.quantity, 0));
export const subtotal = computed(() => cart.items.reduce((n, i) => n + cents(lineTotal(i)), 0) / 100);
export const inCart = (id) => cart.items.find((i) => i.id === id);

const facts = (p) => ({ name: p.name, selling: p.sale_price ?? p.price, usual: p.usual_price, image: p.images[0] ?? null, icon: p.category.icon, available: p.in_stock, offer: p.promo, category: p.category.id });

/** False when the cart is full. */
export function add(product) {
    const item = inCart(product.id);
    if (!item && cart.items.length >= MAX_LINES) return false;
    if (item) item.quantity = Math.min(MAX_QUANTITY, item.quantity + 1);
    else cart.items.push({ id: product.id, quantity: 1, ...facts(product) });
    price();
    return true;
}

export const remove = (item) => { cart.items = cart.items.filter((i) => i.id !== item.id); };

/** Prices and stock may have changed since the products were put in. */
export async function refresh() {
    if (!cart.items.length) return;
    const products = await api.get('shop/cart', { ids: cart.items.map((i) => i.id).join(',') });
    const now = new Map(products.map((p) => [p.id, p]));
    for (const item of cart.items) Object.assign(item, now.has(item.id) ? facts(now.get(item.id)) : { available: false });
    price();
}
