import { computed, reactive } from 'vue';

/** Lives outside the page, so the cart survives a visit to another admin page. */
export const cart = reactive({ items: [], discount: '', customer: null });

const cents = (n) => Math.round((Number(n) || 0) * 100);

export const lineTotal = (item) => (cents(item.price) * item.quantity) / 100;
export const count = computed(() => cart.items.reduce((n, i) => n + i.quantity, 0));
export const subtotal = computed(() => cart.items.reduce((sum, i) => sum + cents(lineTotal(i)), 0) / 100);
export const total = computed(() => (cents(subtotal.value) - cents(cart.discount)) / 100);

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
