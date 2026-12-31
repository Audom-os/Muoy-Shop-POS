import { computed, reactive, ref } from 'vue';

/** Lives outside the page, so the cart survives a visit to another admin page. */
export const cart = reactive({ items: [], discount: '', customer: null });

const cents = (n) => Math.round((Number(n) || 0) * 100);

export const lineTotal = (item) => (cents(item.price) * item.quantity) / 100;
export const count = computed(() => cart.items.reduce((n, i) => n + i.quantity, 0));
export const subtotal = computed(() => cart.items.reduce((sum, i) => sum + cents(lineTotal(i)), 0) / 100);
export const total = computed(() => (cents(subtotal.value) - cents(cart.discount)) / 100);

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

export const draftTotal = (draft) => (draft.items.reduce((sum, i) => sum + cents(lineTotal(i)), 0) - cents(draft.discount)) / 100;

export function holdCart() {
    if (!cart.items.length) return;
    const { items, discount, customer } = JSON.parse(JSON.stringify(cart));
    keep([{ id: Date.now(), at: new Date().toISOString(), items, discount, customer }, ...drafts.value]);
    clearCart();
}

export const dropDraft = (draft) => keep(drafts.value.filter((d) => d.id !== draft.id));

/** Brings a draft back. A cart that is still open becomes a draft itself. */
export function openDraft(draft) {
    dropDraft(draft);
    holdCart();
    Object.assign(cart, { items: draft.items, discount: draft.discount, customer: draft.customer });
}

export const inCart = (id) => cart.items.find((i) => i.id === id);

export function addToCart(product) {
    const item = inCart(product.id);
    if (item) {
        item.stock = product.stock;
        item.quantity++;
    } else {
        cart.items.push({ id: product.id, name: product.name, price: product.sale_price ?? product.price, stock: product.stock, quantity: 1 });
    }
}

export function changeQuantity(item, by) {
    item.quantity += by;
    if (item.quantity < 1) cart.items.splice(cart.items.indexOf(item), 1);
}

export function clearCart() {
    cart.items = [];
    cart.discount = '';
    cart.customer = null;
}
