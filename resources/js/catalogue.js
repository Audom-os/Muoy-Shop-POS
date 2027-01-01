import { computed, ref, shallowRef, watch } from 'vue';
import api from './api';
import { recall, remember } from './kept';
import { auth, toastError } from './store';
import { onSent, unsent } from './unsent';

/**
 * All products and customers of the shop, kept on this device. The POS finds them here: at once, and without Internet.
 * From the server comes only what changed since the last time.
 */
const KEY = 'catalogue';
const EMPTY = { at: null, products: [], categories: [], promotions: [], customers: [], customers_mark: null };
const now = shallowRef(EMPTY);
export const ready = ref(false);
export const customers = computed(() => now.value.customers);

/** What the unsent sales took off the shelf. The server does not know of it yet. */
const taken = computed(() => {
    const pieces = new Map();
    for (const { payload } of unsent.value) for (const i of payload.items) pieces.set(i.product_id, (pieces.get(i.product_id) ?? 0) + i.quantity);
    return pieces;
});

/** The same as Product::sellingPrice(). */
function sellingPrice(p, promotion) {
    const price = p.sale_price ?? p.price;
    if (promotion?.percent_off == null) return price;
    return Math.min(price, Math.round(Number((Math.round(p.price * 100) * (100 - promotion.percent_off) / 100).toFixed(6))) / 100);
}

const plain = (text) => (text ?? '').toLowerCase().replace(/[\u200b-\u200d]/g, ''); // Khmer is written with and without invisible spaces

/** Every item with all its colours, newest first, like Product::onePerGroup() and ProductController::withColours(). */
const families = computed(() => {
    const [categories, promotions] = [now.value.categories, now.value.promotions].map((rows) => new Map(rows.map((row) => [row.id, row])));
    const all = new Map();
    for (const p of now.value.products) {
        const promotion = promotions.get(p.promotion_id) ?? null;
        const ending = ` – ${p.variant}`;
        const colour = {
            ...p,
            title: p.variant && p.name.endsWith(ending) ? p.name.slice(0, -ending.length) : p.name,
            images: p.image ? [p.image] : [],
            stock: p.stock - (taken.value.get(p.id) ?? 0),
            selling_price: sellingPrice(p, promotion),
            category: categories.get(p.category_id) ?? { id: p.category_id, icon: 'other' },
            promotion,
            words: plain(`${p.name}\n${p.sku}`),
        };
        const family = p.group_id ?? p.id;
        if (all.has(family)) all.get(family).push(colour);
        else all.set(family, [colour]);
    }
    const list = [...all.values()];
    for (const colours of list) colours.sort((a, b) => b.id - a.id);
    return list.sort((a, b) => b[0].id - a[0].id);
});

/** Items to tap on, one for all its colours: what can be handed over now first. */
export function findItems({ search, category }) {
    const terms = plain(search).split(/\s+/).filter(Boolean);
    const fits = (p) => (!category || p.category_id === category) && terms.every((term) => p.words.includes(term));
    const found = families.value.flatMap((colours) => {
        const some = colours.filter(fits);
        return some.length ? [{ ...(some.find((p) => p.stock > 0) ?? some[0]), colours: colours.length > 1 ? colours : [] }] : [];
    });
    return [...found.filter((p) => p.stock > 0), ...found.filter((p) => p.stock <= 0)];
}

export const findCode = (sku) => families.value.flat().find((p) => p.sku?.toLowerCase() === sku.toLowerCase());

const phone = (text) => (text ?? '').replace(/\D/g, '').replace(/^(855|0)/, '');
export function findCustomers(search) {
    const term = plain(search.trim()), digits = phone(search);
    if (!term) return customers.value;
    return customers.value.filter((c) => plain(c.name).includes(term) || c.phone?.includes(term) || (digits.length > 2 && /^[+\d\s-]+$/.test(term) && phone(c.phone).includes(digits)));
}

async function ask() {
    const { at, products, customers_mark: mark } = now.value;
    const news = await api.get('admin/catalogue', { since: at, customers: mark });
    const rows = new Map(at ? products.map((p) => [p.id, p]) : []);
    for (const p of news.products) rows.set(p.id, p);
    if (rows.size !== news.count && at) { // something was deleted
        now.value = { ...now.value, at: null };
        return ask();
    }
    now.value = { at: news.at, products: [...rows.values()], categories: news.categories, promotions: news.promotions, customers: news.customers ?? now.value.customers, customers_mark: news.customers_mark };
    ready.value = true;
    return remember(KEY, now.value);
}

let asking = null;
let again = false;
/** Fetches what changed. Asked while it is busy, it looks once more afterwards. */
export function refreshCatalogue() {
    if (asking) again = true;
    asking ??= ask().finally(() => {
        asking = null;
        if (again) {
            again = false;
            refreshCatalogue().catch(() => {});
        }
    });
    return asking;
}

/** For the POS when it opens: first what is kept, then what is new. */
export async function openCatalogue() {
    if (!ready.value) {
        const kept = await recall(KEY);
        if (kept && !ready.value) {
            now.value = { ...EMPTY, ...kept };
            ready.value = true;
        }
    }
    await refreshCatalogue().catch((e) => { if (!ready.value) toastError(e); });
}

// The answer to a sale says what is left of its items.
onSent(({ stocks = {} }) => {
    now.value = { ...now.value, products: now.value.products.map((p) => (p.id in stocks ? { ...p, stock: stocks[p.id] } : p)) };
    if (ready.value) refreshCatalogue().catch(() => {});
});

watch(() => auth.user?.id, (id) => {
    if (id) return;
    now.value = EMPTY;
    ready.value = false;
});
