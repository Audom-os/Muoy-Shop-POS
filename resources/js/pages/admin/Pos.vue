<script setup>
import { nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import api from '../../api';
import ColourDialog from '../../components/ColourDialog.vue';
import CustomerPicker from '../../components/CustomerPicker.vue';
import DraftList from '../../components/DraftList.vue';
import Icon from '../../components/Icon.vue';
import LocalNotice from '../../components/LocalNotice.vue';
import LoadMore from '../../components/LoadMore.vue';
import Modal from '../../components/Modal.vue';
import NewProductDialog from '../../components/NewProductDialog.vue';
import PaymentDialog from '../../components/PaymentDialog.vue';
import PromoNote from '../../components/PromoNote.vue';
import ProductTile from '../../components/ProductTile.vue';
import SaleDone from '../../components/SaleDone.vue';
import SearchBox from '../../components/SearchBox.vue';
import { khr, usd } from '../../format';
import { itemFacts } from '../../itemFacts';
import { holdPage } from '../../live';
import { useNewOrders } from '../../newOrders';
import { addToCart, cart, changeQuantity, clearCart, count, customerDiscount, discountOk, drafts, extraDiscount, holdCart, inCart, lineTotal, openDraft, promo, subtotal, total } from '../../posCart';
import { adminHome, loadShop, may, shop, toast, toastError } from '../../store';
import { usePage } from '../../usePage';

const waiting = useNewOrders();
const filters = reactive({ search: '', category: '', per_page: 48, first: 'stocked', grouped: 1 });
const { page, loading, load, more } = usePage('admin/products', filters);
const searchBox = ref(null);
const list = ref(null);
const cartOpen = ref(false); // phones only: the cart covers the products
const paying = ref(false);
const choosing = ref(false); // the customer
const listing = ref(false); // the drafts
const adding = ref(false); // an item the search did not find
const colouring = ref(null); // the item whose colour is being chosen
const sale = ref(null); // the sale just finished
// The change to give back is only shown here.
watch(sale, (now) => { holdPage.value = Boolean(now); });
onBeforeUnmount(() => { holdPage.value = false; });

if (!shop.ready) loadShop().catch(toastError);

// A new search or category starts at the top of the list again.
watch(page, (now) => { if (now?.current_page === 1 && !now.quiet) list.value?.scrollTo(0, 0); });

/** One tile stands for all colours of an item, so those with several ask which one. A barcode already says it. */
const quantityOf = (product) => itemFacts(product).all.reduce((sum, c) => sum + (inCart(c.id)?.quantity ?? 0), 0);
function tapped(product) {
    if (product.colours.length > 1) colouring.value = product;
    else addToCart(product);
}
function pickColour(colour) {
    addToCart({ ...colour, promotion: colouring.value.promotion }); // the same for every colour
    colouring.value = null;
}

/** A barcode scanner types the code and presses Enter. */
async function scan() {
    const code = filters.search.trim();
    if (!code) return;
    try {
        const [product] = (await api.get('admin/products', { sku: code })).data;
        if (product) {
            addToCart(product);
            if (filters.search.trim() === code) filters.search = '';
        } else if (page.value && !loading.value && !page.value.data.length) {
            toast(`រកមិនឃើញកូដ «${code}»`, true);
        }
    } catch (e) {
        toastError(e);
    }
}

/** The new item goes straight into the cart, as if it had been scanned. */
async function added(sku) {
    adding.value = false;
    if (filters.search) filters.search = ''; // this loads the list again
    else load();
    toast('បានបន្ថែមទំនិញថ្មី');
    loadShop().catch(() => {});
    try {
        const [product] = (await api.get('admin/products', { sku })).data;
        if (product) addToCart(product);
    } catch (e) {
        toastError(e);
    }
}

function paid(result) {
    paying.value = false;
    cartOpen.value = false;
    sale.value = result;
    clearCart();
    load(); // fresh stock numbers, from the top
}

function choose(customer) {
    cart.customer = customer;
    choosing.value = false;
}

function hold() {
    holdCart();
    cartOpen.value = false;
    toast('បានដាក់ជា Draft');
    if (matchMedia('(pointer: fine)').matches) searchBox.value?.focus();
}

function resume(draft) {
    openDraft(draft);
    listing.value = false;
    cartOpen.value = true;
}

function next() {
    sale.value = null;
    nextTick(() => searchBox.value?.focus());
}

function keys(event) {
    if (paying.value || choosing.value || listing.value || adding.value || colouring.value || sale.value) return;
    if (event.key === 'F2') {
        event.preventDefault();
        searchBox.value?.focus();
    } else if (event.key === 'F8' && cart.items.length) {
        event.preventDefault();
        hold();
    } else if (event.key === 'F9' && cart.items.length && discountOk.value) {
        event.preventDefault();
        paying.value = true;
    }
}
onMounted(() => {
    window.addEventListener('keydown', keys);
    if (matchMedia('(pointer: fine)').matches) searchBox.value?.focus();
});
onBeforeUnmount(() => window.removeEventListener('keydown', keys));

const chip = (on) => ['min-h-11 shrink-0 rounded-lg border px-4 text-[15px]', on ? 'border-ink bg-ink text-white' : 'border-line bg-white hover:border-ink'];
</script>

<template>
    <SaleDone v-if="sale" :sale="sale" @next="next" />

    <div v-else class="flex h-dvh flex-col bg-mist">
        <header class="on-dark flex h-16 shrink-0 items-center gap-3 bg-ink px-3 text-white sm:px-4">
            <RouterLink :to="may('reports') ? adminHome() : { name: 'sales' }" class="flex min-h-11 items-center gap-2 rounded-lg px-2 text-[15px] hover:bg-white/10" aria-label="ត្រឡប់ទៅផ្ទាំងគ្រប់គ្រង"><Icon name="back" /><span class="max-sm:hidden">គ្រប់គ្រង</span></RouterLink>
            <img src="/images/logo-mark.png" alt="Muoy Shop" class="h-8 w-auto invert max-sm:hidden">
            <h1 class="text-lg">POS</h1>
            <RouterLink v-if="waiting" :to="{ name: 'orders', query: { status: 'new' } }" class="num flex min-h-11 items-center gap-2 rounded-lg bg-bad px-3 text-[15px] font-medium whitespace-nowrap" :aria-label="`ការបញ្ជាទិញថ្មី ${waiting}`"><Icon name="cart" />{{ waiting }}<span class="max-lg:hidden">បញ្ជាទិញថ្មី</span></RouterLink>
            <button v-if="drafts.length" type="button" class="num flex min-h-11 items-center gap-2 rounded-lg bg-white px-3 text-[15px] font-medium whitespace-nowrap text-ink" @click="listing = true"><Icon name="pause" /><span class="max-sm:hidden">Drafts</span>{{ drafts.length }}</button>
            <form role="search" class="ml-auto w-full max-w-md" @submit.prevent="scan">
                <SearchBox ref="searchBox" v-model="filters.search" placeholder="ស្កេន barcode ឬវាយឈ្មោះ (F2)" aria-label="ស្កេន ឬស្វែងរកទំនិញ" />
            </form>
        </header>
        <LocalNotice />

        <div class="flex min-h-0 flex-1">
            <main class="flex min-w-0 flex-1 flex-col">
                <div class="flex shrink-0 gap-2 overflow-x-auto p-3 sm:px-4 md:flex-wrap">
                    <button type="button" :class="chip(!filters.category)" :aria-pressed="!filters.category" @click="filters.category = ''">ទាំងអស់</button>
                    <button v-for="c in shop.categories" :key="c.id" type="button" :class="chip(filters.category === c.id)" :aria-pressed="filters.category === c.id" @click="filters.category = c.id">{{ c.name }}</button>
                </div>
                <div ref="list" class="min-h-0 flex-1 overflow-y-auto px-3 pb-4 sm:px-4">
                    <p v-if="!page" class="py-20 text-center text-soft">{{ loading ? 'កំពុងផ្ទុក…' : 'មិនអាចផ្ទុកបានទេ' }}</p>
                    <div v-else-if="!page.data.length" class="mx-auto max-w-sm space-y-3 py-16 text-center">
                        <p class="text-lg wrap-anywhere">{{ filters.search.trim() ? `រកមិនឃើញ «${filters.search.trim()}»` : 'មិនទាន់មានទំនិញទេ' }}</p>
                        <button v-if="filters.category && filters.search.trim()" type="button" class="btn btn-line w-full" @click="filters.category = ''"><Icon name="search" />រកក្នុងប្រភេទទាំងអស់</button>
                        <button v-if="may('products')" type="button" class="btn btn-dark w-full" @click="adding = true"><Icon name="plus" />បន្ថែមទំនិញថ្មី</button>
                    </div>
                    <div v-else class="tile-grid">
                        <ProductTile v-for="p in page.data" :key="p.id" :product="p" :quantity="quantityOf(p)" @add="tapped" />
                    </div>
                    <LoadMore :page="page" :loading="loading" @more="more" />
                </div>
                <button v-if="count" type="button" class="btn btn-dark m-3 mt-0 min-h-14 shrink-0 justify-between text-lg lg:hidden" @click="cartOpen = true"><span class="flex items-center gap-2"><Icon name="cart" />មើលកន្ត្រក ({{ count }})</span><b class="num">{{ usd(total) }}</b></button>
            </main>

            <aside class="flex w-full flex-col bg-white lg:w-96 lg:border-l lg:border-line" :class="cartOpen ? 'max-lg:fixed max-lg:inset-0 max-lg:z-20' : 'max-lg:hidden'" aria-label="កន្ត្រក">
                <div class="flex min-h-14 shrink-0 items-center justify-between border-b border-line pr-2 pl-4">
                    <h2 class="text-lg">កន្ត្រក <span v-if="count" class="num">({{ count }})</span></h2>
                    <div class="flex">
                        <button v-if="cart.items.length" type="button" class="min-h-11 px-3 text-[15px] text-bad hover:underline" @click="clearCart">សម្អាត</button>
                        <button type="button" class="icon-btn lg:hidden" aria-label="បិទកន្ត្រក" @click="cartOpen = false"><Icon name="close" /></button>
                    </div>
                </div>
                <div class="flex shrink-0 items-center border-b border-line">
                    <button type="button" class="flex min-h-14 min-w-0 flex-1 items-center gap-3 px-4 py-2 text-left hover:bg-mist" :aria-label="`អតិថិជន៖ ${cart.customer?.name ?? 'អតិថិជនទូទៅ'}។ ចុចដើម្បីប្ដូរ`" @click="choosing = true">
                        <Icon name="users" />
                        <span class="min-w-0 flex-1"><span class="block truncate text-[15px]" :class="cart.customer && 'font-medium'">{{ cart.customer?.name ?? 'អតិថិជនទូទៅ' }}</span><span v-if="cart.customer?.phone" class="num block text-sm text-soft">{{ cart.customer.phone }}</span></span>
                        <span v-if="cart.customer?.discount > 0" class="num shrink-0 rounded bg-good-bg px-2 py-0.5 text-sm font-medium text-good">បញ្ចុះតម្លៃ {{ cart.customer.discount }}%</span>
                        <span v-if="!cart.customer" class="shrink-0 text-[15px] font-medium underline underline-offset-4">ជ្រើសរើស</span>
                    </button>
                    <button v-if="cart.customer" type="button" class="icon-btn mr-2" aria-label="ដកអតិថិជនចេញ" @click="cart.customer = null"><Icon name="close" /></button>
                </div>
                <p v-if="cart.customer?.owed > 0" class="num shrink-0 border-b border-line bg-warn-bg px-4 py-1.5 text-sm text-warn">អតិថិជននេះនៅជំពាក់ {{ usd(cart.customer.owed) }}</p>
                <div v-if="!cart.items.length" class="min-h-0 flex-1 overflow-y-auto">
                    <p class="px-6 text-center text-soft" :class="drafts.length ? 'py-8' : 'py-20'">ស្កេន ឬចុចលើទំនិញ ដើម្បីបញ្ចូលកន្ត្រក</p>
                    <template v-if="drafts.length">
                        <h3 class="num border-y border-line bg-mist px-4 py-2 text-[15px]">Drafts ({{ drafts.length }})</h3>
                        <DraftList @pick="resume" />
                    </template>
                </div>
                <ul v-else class="min-h-0 flex-1 divide-y divide-line overflow-y-auto">
                    <li v-for="i in cart.items" :key="i.id" class="px-4 py-3">
                        <p class="flex justify-between gap-3 text-[15px]"><span>{{ i.name }}</span><b class="num shrink-0">{{ usd(lineTotal(i)) }}</b></p>
                        <PromoNote :item="i" :promo="promo" />
                        <div class="mt-2 flex items-center gap-1">
                            <button type="button" class="icon-btn border border-line" :aria-label="i.quantity > 1 ? `បន្ថយ ${i.name}` : `ដក ${i.name} ចេញ`" @click="changeQuantity(i, -1)"><Icon :name="i.quantity > 1 ? 'minus' : 'trash'" class="size-4" /></button>
                            <span class="num w-10 text-center text-lg font-medium">{{ i.quantity }}</span>
                            <button type="button" class="icon-btn border border-line" :aria-label="`បន្ថែម ${i.name}`" @click="changeQuantity(i, 1)"><Icon name="plus" class="size-4" /></button>
                            <span class="num ml-2 text-[15px] text-soft">× {{ usd(i.price) }}</span>
                        </div>
                        <p v-if="i.quantity > i.stock" class="num mt-1.5 text-sm text-warn">{{ i.stock > 0 ? `លើសស្តុក (សល់ ${i.stock})` : 'អស់ស្តុក — នៅតែលក់បាន' }}</p>
                    </li>
                </ul>
                <div class="shrink-0 space-y-2 border-t border-line p-4">
                    <template v-if="cart.customer?.discount > 0 && cart.items.length">
                        <p class="num flex justify-between"><span>តម្លៃទំនិញ</span><span>{{ usd(subtotal) }}</span></p>
                        <p v-if="customerDiscount" class="num flex justify-between font-medium text-good"><span>បញ្ចុះតម្លៃ {{ cart.customer.discount }}%</span><span>−{{ usd(customerDiscount) }}</span></p>
                    </template>
                    <p v-if="(cart.customer?.discount > 0 || cart.extra > 0) && cart.items.some((i) => i.promo)" class="text-sm text-soft">ទំនិញ Promotion មិនបញ្ចុះ % ទៀតទេ</p>
                    <label class="flex items-center justify-between gap-3"><span>{{ cart.customer?.discount > 0 ? 'បញ្ចុះថែម (%)' : 'បញ្ចុះតម្លៃ (%)' }}</span><span v-if="extraDiscount && discountOk" class="num ml-auto font-medium text-good">−{{ usd(extraDiscount) }}</span><span class="relative"><input v-model="cart.extra" type="number" min="0" max="100" step="0.5" inputmode="decimal" class="field num w-28 pr-9! text-right" placeholder="0"><span class="pointer-events-none absolute inset-y-0 right-3.5 flex items-center text-soft" aria-hidden="true">%</span></span></label>
                    <p v-if="!discountOk" class="text-[15px] text-bad">បញ្ចុះតម្លៃសរុបត្រូវនៅចន្លោះ 0 ដល់ 100%</p>
                    <p class="num flex items-baseline justify-between"><span class="text-lg font-bold">សរុប</span><span class="text-right"><b class="block text-3xl leading-tight">{{ usd(total) }}</b><span class="text-soft">{{ khr(total) }}</span></span></p>
                    <div class="grid grid-cols-[auto_1fr] gap-2">
                    <button type="button" class="btn btn-line min-h-14 px-4 text-base" :disabled="!cart.items.length" @click="hold"><Icon name="pause" />Draft<span class="text-sm font-normal text-soft max-lg:hidden">F8</span></button>
                    <button type="button" class="btn btn-dark min-h-14 text-lg" :disabled="!cart.items.length || !discountOk" @click="paying = true">គិតលុយ<span class="text-sm font-normal opacity-70 max-lg:hidden">F9</span></button>
                    </div>
                </div>
            </aside>
        </div>
        <CustomerPicker v-if="choosing" :selected="cart.customer" @close="choosing = false" @pick="choose" />
        <ColourDialog v-if="colouring" :product="colouring" @close="colouring = null" @pick="pickColour" />
        <NewProductDialog v-if="adding" :typed="filters.search.trim()" :category="filters.category" @close="adding = false" @saved="added" />
        <Modal v-if="listing" title="Drafts" @close="listing = false">
            <p v-if="!drafts.length" class="py-6 text-center text-soft">គ្មាន Draft ទេ</p>
            <DraftList class="-mx-5 -my-5" @pick="resume" />
        </Modal>
        <PaymentDialog v-if="paying" @close="paying = false" @paid="paid" />
    </div>
</template>
