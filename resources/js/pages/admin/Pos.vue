<script setup>
import { computed, defineAsyncComponent, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import api from '../../api';
import { findCode, findItems, openCatalogue, ready, refreshCatalogue } from '../../catalogue';
import CartLine from '../../components/CartLine.vue';
import CustomerPicker from '../../components/CustomerPicker.vue';
import DiscountInput from '../../components/DiscountInput.vue';
import DraftList from '../../components/DraftList.vue';
import Icon from '../../components/Icon.vue';
import LocalNotice from '../../components/LocalNotice.vue';
import LoadMore from '../../components/LoadMore.vue';
import Modal from '../../components/Modal.vue';
import NetNotice from '../../components/NetNotice.vue';
import OrderAlarm from '../../components/OrderAlarm.vue';
import NewProductDialog from '../../components/NewProductDialog.vue';
import PaymentDialog from '../../components/PaymentDialog.vue';
import QuantityDialog from '../../components/QuantityDialog.vue';
import ProductTile from '../../components/ProductTile.vue';
import SaleDone from '../../components/SaleDone.vue';
import SearchBox from '../../components/SearchBox.vue';
import { khr, usd } from '../../format';
import { itemFacts } from '../../itemFacts';
import { holdPage, onLive } from '../../live';
import { useNewOrders } from '../../newOrders';
import { addToCart, cart, changeQuantity, clearCart, count, customerDiscount, discountOk, discountRoom, drafts, extraDiscount, extraOk, holdCart, inCart, openDraft, ownDiscount, setQuantity, subtotal, tap, total } from '../../posCart';
import { loadShop, may, shop, toast, toastError } from '../../store';
import { lastSent } from '../../unsent';

const CameraScan = defineAsyncComponent(() => import('../../components/CameraScan.vue')); // only for those who use it

const waiting = useNewOrders();
const filters = reactive({ search: '', category: '' });
// The items are on this device already. Only as many tiles as can be seen are drawn.
const STEP = 48;
const shown = ref(STEP);
const loading = ref(true);
const found = computed(() => findItems(filters));
const page = computed(() => (ready.value ? { data: found.value.slice(0, shown.value), current_page: Math.ceil(shown.value / STEP), last_page: Math.ceil(found.value.length / STEP) } : null));
const more = () => { if (shown.value < found.value.length) shown.value += STEP; };
const refresh = () => refreshCatalogue().catch(() => {});
openCatalogue().finally(() => { loading.value = false; });
onLive('admin', refresh);
const searchBox = ref(null);
const list = ref(null);
const cartOpen = ref(false); // phones only: the cart covers the products
const paying = ref(false);
const choosing = ref(false); // the customer
const listing = ref(false); // the drafts
const adding = ref(false); // an item the search did not find
const asked = ref(null); // the product whose number of pieces is being chosen
const tapping = ref(false); // what a tap on a product does
const TAPS = [['add', 'ថែម 1 ភ្លាម', 'ចុចម្ដង ចូលកន្ត្រក 1។ ទំនិញច្រើនពណ៌ បើកផ្ទាំងឱ្យជ្រើសពណ៌'], ['ask', 'ជ្រើសចំនួន', 'បើកផ្ទាំងសម្រាប់ថែម ឬដក មុនដាក់ចូលកន្ត្រក']];
const sale = ref(null); // the sale just finished
// The change to give back is only shown here.
watch(sale, (now) => { holdPage.value = Boolean(now); });
onBeforeUnmount(() => { holdPage.value = false; });

if (!shop.ready) loadShop().catch(() => {}); // the list says it when nothing can be loaded

// A new search or category starts at the top of the list again.
watch(filters, () => {
    shown.value = STEP;
    list.value?.scrollTo(0, 0);
});

/** A barcode scanner types the code and presses Enter. */
async function scan() {
    const code = filters.search.trim();
    if (!code) return;
    const known = findCode(code);
    if (known) {
        addToCart(known);
        filters.search = '';
        return;
    }
    try {
        // Perhaps somebody has just added it.
        const [product] = found.value.length ? [] : (await api.get('admin/products', { sku: code })).data;
        if (product) {
            addToCart(product);
            if (filters.search.trim() === code) filters.search = '';
            refresh();
        } else if (!found.value.length) {
            toast(`រកមិនឃើញកូដ «${code}»`, true);
        }
    } catch (e) {
        toastError(e);
    }
}

/** The camera reads one code after the other. The last one stays in sight, for more pieces of it or none. */
const filming = ref(false);
const last = ref(null); // { id } or { unknown }
const lastLine = computed(() => last.value && inCart(last.value.id));
const product = (code) => [code, `0${code}`, code.replace(/^0(?=\d{12}$)/, '')].map(findCode).find(Boolean); // the same number has 12 or 13 digits, as the reader likes
async function filmed(code) {
    let known = product(code);
    try {
        if (!known) [known] = (await api.get('admin/products', { sku: code })).data; // perhaps somebody has just added it
    } catch { /* without Internet only those of this device */ }
    if (known) addToCart(known);
    last.value = known ? { id: known.id } : { unknown: code };
    return Boolean(known);
}

/** The new item goes straight into the cart, as if it had been scanned. */
async function added(sku) {
    adding.value = false;
    filters.search = '';
    refresh();
    toast('បានបន្ថែមទំនិញថ្មី');
    loadShop().catch(() => {});
    try {
        const [product] = (await api.get('admin/products', { sku })).data;
        if (product) addToCart(product);
    } catch (e) {
        toastError(e);
    }
}

/** One tile stands for all colours of an item, so those with several always ask. A barcode says which one. */
const quantityOf = (product) => itemFacts(product).all.reduce((sum, c) => sum + (inCart(c.id)?.quantity ?? 0), 0);
function tapped(product) {
    if (tap.value === 'ask' || product.colours?.length > 1) asked.value = product;
    else addToCart(product);
}

function counted(list) {
    for (const line of list) setQuantity(...line);
    asked.value = null;
}

const clearing = ref(false); // asks once more
function clear() {
    if (clearing.value) clearCart();
    clearing.value = !clearing.value;
}

function paid(result) {
    paying.value = false;
    cartOpen.value = false;
    sale.value = result;
    clearCart();
    filters.search = '';
    shown.value = STEP;
}

// The server has written the sale on the screen: now it has its invoice number.
watch(lastSent, (sent) => { if (sale.value?.unsent && sale.value.client_key === sent.key) sale.value = sent.sale; });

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
    if (paying.value || choosing.value || listing.value || adding.value || asked.value || tapping.value || filming.value || sale.value) return;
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
            <RouterLink :to="{ name: may('reports') ? 'dashboard' : 'sales' }" class="flex min-h-11 items-center gap-2 rounded-lg px-2 text-[15px] hover:bg-white/10" aria-label="ត្រឡប់ទៅផ្ទាំងគ្រប់គ្រង"><Icon name="back" /><span class="max-sm:hidden">គ្រប់គ្រង</span></RouterLink>
            <img src="/images/logo-mark.png" alt="Muoy Shop" class="h-8 w-auto invert max-sm:hidden">
            <h1 class="text-lg">POS</h1>
            <RouterLink v-if="waiting" :to="{ name: 'orders', query: { status: 'new' } }" class="num flex min-h-11 items-center gap-2 rounded-lg bg-bad px-3 text-[15px] font-medium whitespace-nowrap" :aria-label="`ការបញ្ជាទិញថ្មី ${waiting}`"><Icon name="cart" />{{ waiting }}<span class="max-lg:hidden">បញ្ជាទិញថ្មី</span></RouterLink>
            <button v-if="drafts.length" type="button" class="num flex min-h-11 items-center gap-2 rounded-lg bg-white px-3 text-[15px] font-medium whitespace-nowrap text-ink" @click="listing = true"><Icon name="pause" /><span class="max-sm:hidden">Drafts</span>{{ drafts.length }}</button>
            <form role="search" class="ml-auto w-full max-w-md" @submit.prevent="scan">
                <SearchBox ref="searchBox" v-model="filters.search" placeholder="ស្កេន barcode ឬវាយឈ្មោះ (F2)" aria-label="ស្កេន ឬស្វែងរកទំនិញ" camera @camera="last = null; filming = true" />
            </form>
        </header>
        <LocalNotice />
        <NetNotice />
        <OrderAlarm />

        <div class="flex min-h-0 flex-1">
            <main class="flex min-w-0 flex-1 flex-col">
                <div class="flex shrink-0 items-start">
                <div class="flex min-w-0 flex-1 gap-2 overflow-x-auto p-3 sm:px-4 md:flex-wrap">
                    <button type="button" :class="chip(!filters.category)" :aria-pressed="!filters.category" @click="filters.category = ''">ទាំងអស់</button>
                    <button v-for="c in shop.categories" :key="c.id" type="button" :class="chip(filters.category === c.id)" :aria-pressed="filters.category === c.id" @click="filters.category = c.id">{{ c.name }}</button>
                </div>
                <button type="button" class="icon-btn my-3 mr-3 size-11 border border-line bg-white text-ink sm:mr-4" :aria-label="`ពេលចុចលើទំនិញ៖ ${TAPS.find(([key]) => key === tap)[1]}។ ចុចដើម្បីប្ដូរ`" @click="tapping = true"><Icon name="gear" /></button>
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
                    <button type="button" class="icon-btn size-11! text-ink lg:hidden" aria-label="បិទកន្ត្រក" @click="cartOpen = false"><Icon name="close" /></button>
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
                    <CartLine v-for="i in cart.items" :key="i.id" :item="i" />
                    <!-- Far from the button that closes the cart, and only after a second tap. -->
                    <li class="p-4 text-center"><button type="button" class="btn" :class="clearing ? 'btn-bad' : 'text-soft hover:text-bad'" @click="clear" @blur="clearing = false"><Icon name="trash" class="size-4" />{{ clearing ? 'ចុចម្ដងទៀត ដើម្បីសម្អាតទាំងអស់' : 'សម្អាតកន្ត្រក' }}</button></li>
                </ul>
                <div class="shrink-0 space-y-2 border-t border-line p-4">
                    <template v-if="cart.customer?.discount > 0 && cart.items.length">
                        <p class="num flex justify-between"><span>តម្លៃទំនិញ</span><span>{{ usd(subtotal) }}</span></p>
                        <p v-if="customerDiscount" class="num flex justify-between font-medium text-good"><span>បញ្ចុះតម្លៃ {{ cart.customer.discount }}%</span><span>−{{ usd(customerDiscount) }}</span></p>
                    </template>
                    <p v-if="ownDiscount && cart.items.some((i) => i.offer)" class="num text-sm text-soft">សមាជិកមានបញ្ចុះតម្លៃ {{ cart.customer.discount }}% មិនប្រើ Promotion ទេ</p>
                    <p v-else-if="cart.extra > 0 && cart.items.some((i) => i.promo)" class="text-sm text-soft">ទំនិញ Promotion មិនបញ្ចុះថែមទេ</p>
                    <div class="flex items-center gap-2">
                        <label for="cart-discount" class="mr-auto">{{ cart.customer?.discount > 0 ? 'បញ្ចុះថែម' : 'បញ្ចុះសរុប' }}</label>
                        <span v-if="cart.unit !== '$' && extraDiscount && extraOk" class="num font-medium text-good">−{{ usd(extraDiscount) }}</span>
                        <DiscountInput id="cart-discount" v-model:amount="cart.extra" v-model:unit="cart.unit" :max="discountRoom" />
                    </div>
                    <p v-if="!extraOk && cart.items.length" class="num text-[15px] text-bad" role="alert">{{ cart.unit === '$' ? (discountRoom ? `បញ្ចុះបានពី $0 ដល់ ${usd(discountRoom)}` : 'គ្មានទំនិញដែលអាចបញ្ចុះបានទេ') : 'បញ្ចុះតម្លៃសរុបត្រូវនៅចន្លោះ 0 ដល់ 100%' }}</p>
                    <p class="num flex items-baseline justify-between"><span class="text-lg font-bold">សរុប</span><span class="text-right"><b class="block text-3xl leading-tight">{{ usd(total) }}</b><span class="text-soft">{{ khr(total) }}</span></span></p>
                    <div class="grid grid-cols-[auto_1fr] gap-2">
                    <button type="button" class="btn btn-line min-h-14 px-4 text-base" :disabled="!cart.items.length" @click="hold"><Icon name="pause" />Draft<span class="text-sm font-normal text-soft max-lg:hidden">F8</span></button>
                    <button type="button" class="btn btn-dark min-h-14 text-lg" :disabled="!cart.items.length || !discountOk" @click="paying = true">គិតលុយ<span class="text-sm font-normal opacity-70 max-lg:hidden">F9</span></button>
                    </div>
                </div>
            </aside>
        </div>
        <CustomerPicker v-if="choosing" :selected="cart.customer" @close="choosing = false" @pick="choose" />
        <QuantityDialog v-if="asked" :product="asked" @close="asked = null" @save="counted" />
        <Modal v-if="tapping" title="ពេលចុចលើទំនិញ" sheet @close="tapping = false">
            <div class="space-y-2" role="radiogroup" aria-label="ពេលចុចលើទំនិញ">
                <label v-for="[key, text, about] in TAPS" :key="key" class="flex cursor-pointer items-center gap-3 rounded-lg border p-4 has-focus-visible:outline-2" :class="tap === key ? 'border-ink ring-1 ring-ink' : 'border-line'">
                    <input type="radio" name="tap" :value="key" :checked="tap === key" class="size-5 shrink-0 accent-ink" @change="tap = key; tapping = false">
                    <span><b class="block font-medium">{{ text }}</b><span class="text-[15px] text-soft">{{ about }}</span></span>
                </label>
                <p class="pt-1 text-sm text-soft">ចាំតែលើទូរស័ព្ទ ឬកុំព្យូទ័រនេះ។ ការស្កេន barcode ថែម 1 ភ្លាមជានិច្ច។</p>
            </div>
        </Modal>
        <CameraScan v-if="filming" :take="filmed" @close="filming = false">
            <p v-if="last?.unknown" class="rounded-lg bg-bad-bg px-3 py-3 text-center font-medium wrap-anywhere text-bad">រកមិនឃើញកូដ «{{ last.unknown }}»</p>
            <div v-else-if="lastLine" class="flex items-center gap-3">
                <span class="min-w-0 flex-1"><span class="line-clamp-2 font-medium">{{ lastLine.name }}</span><span class="num text-[15px] text-soft">{{ usd(lastLine.selling) }}<span v-if="lastLine.quantity > lastLine.stock" class="text-bad"> · ស្តុក {{ lastLine.stock }}</span></span></span>
                <button type="button" class="btn btn-line w-12 px-0!" :aria-label="`បន្ថយ ${lastLine.name}`" @click="changeQuantity(lastLine, -1)"><Icon name="minus" /></button>
                <b class="num w-8 text-center text-xl">{{ lastLine.quantity }}</b>
                <button type="button" class="btn btn-line w-12 px-0!" :aria-label="`បន្ថែម ${lastLine.name}`" @click="changeQuantity(lastLine, 1)"><Icon name="plus" /></button>
            </div>
            <p v-else class="py-2 text-center text-soft">ដាក់ barcode ឬ QR ក្នុងប្រអប់</p>
            <p v-if="count" class="num mt-3 flex justify-between border-t border-line pt-3"><span>កន្ត្រក ({{ count }})</span><b>{{ usd(total) }}</b></p>
        </CameraScan>
        <NewProductDialog v-if="adding" :typed="filters.search.trim()" :category="filters.category" @close="adding = false" @saved="added" />
        <Modal v-if="listing" title="Drafts" @close="listing = false">
            <p v-if="!drafts.length" class="py-6 text-center text-soft">គ្មាន Draft ទេ</p>
            <DraftList class="-mx-5 -my-5" @pick="resume" />
        </Modal>
        <PaymentDialog v-if="paying" @close="paying = false" @paid="paid" />
    </div>
</template>
