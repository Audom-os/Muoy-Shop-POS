<script setup>
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import api from '../../api';
import FormField from '../../components/FormField.vue';
import GrabFee from '../../components/GrabFee.vue';
import Icon from '../../components/Icon.vue';
import MapField from '../../components/MapField.vue';
import PromoNote from '../../components/PromoNote.vue';
import ProductImage from '../../components/ProductImage.vue';
import { AREAS, COURIERS, khr, usd } from '../../format';
import { grabQuote, shopPlace } from '../../grab';
import { onLive } from '../../live';
import { cart, lineTotal, MAX_QUANTITY, percent, promo, refresh, remove, subtotal } from '../../shopCart';
import { loadShop, shop, toastError } from '../../store';
import { telegramOrder } from '../../telegram';

const router = useRouter();
const form = reactive({ name: '', phone: '', area: 'siem_reap', address: '', note: '' });
const errors = ref({});
const problem = ref('');
const busy = ref(false);
// One key per order: if the answer gets lost and the customer taps again, the shop still gets one order.
const newKey = () => [...crypto.getRandomValues(new Uint8Array(16))].map((b) => b.toString(16).padStart(2, '0')).join('')
    .replace(/(.{8})(.{4})(.{4})(.{4})(.{12})/, '$1-$2-$3-$4-$5');
let key = newKey();

refresh().catch(toastError);
onLive('shop', () => refresh().catch(() => {}));
// A page left open since before the shop was on the map would not know the fee.
if (shop.ready && !shopPlace()) loadShop().catch(() => {});

// In town Grab can bring it, for a fee by distance: then the customer marks the place on a map.
// Otherwise they write an address, or leave it empty and fetch the order at the shop.
const place = ref(null);
const grab = ref(false);
const courier = ref('jt'); // to another province
const inTown = computed(() => form.area === 'siem_reap');
const atShop = computed(() => inTown.value && !grab.value && !form.address.trim());
const quote = computed(() => (inTown.value && grab.value ? grabQuote(place.value) : null));
function price(key) {
    const value = shop.settings[`delivery_${key}`];
    return value === '' || value == null ? null : Number(value);
}
const fee = computed(() => {
    if (inTown.value && grab.value) return quote.value && !quote.value.tooFar ? quote.value.usd : null;
    return atShop.value ? 0 : price(inTown.value ? form.area : courier.value);
});
const feeText = computed(() => {
    if (atShop.value) return 'មកយកនៅហាង';
    if (fee.value !== null) return fee.value ? usd(fee.value) : 'ឥតគិតថ្លៃ';
    return inTown.value && grab.value && shopPlace() && !place.value ? 'ជ្រើសទីតាំងលើផែនទី' : 'ហាងនឹងប្រាប់';
});
// The shop gives some customers a discount. It is found by their name and phone number together.
percent.value = 0;
const discount = computed(() => Math.round(subtotal.value * percent.value) / 100);
let timer;
let asked = 0;
function askDiscount() {
    clearTimeout(timer);
    const mine = ++asked;
    percent.value = 0;
    const { name, phone } = form;
    if (!name.trim() || phone.replace(/\D/g, '').length < 8) return;
    timer = setTimeout(async () => {
        // Without an answer the server still takes it off when the order is sent.
        const found = await api.post('shop/discount', { name, phone }).catch(() => null);
        if (found && mine === asked) percent.value = found.percent;
    }, 500);
}
watch(() => [form.name, form.phone], askDiscount);
onBeforeUnmount(() => clearTimeout(timer));
const total = computed(() => Math.round((subtotal.value - discount.value + (fee.value ?? 0)) * 100) / 100);
const blocked = computed(() => cart.items.some((i) => !i.available));

function change(item, by) {
    item.quantity = Math.min(MAX_QUANTITY, Math.max(1, item.quantity + by));
}

async function order() {
    if (inTown.value && grab.value && !place.value) {
        errors.value = { latitude: 'សូមជ្រើសទីតាំងទទួលទំនិញលើផែនទី' };
        document.getElementById('place')?.scrollIntoView({ block: 'center' });
        return;
    }
    busy.value = true;
    errors.value = {};
    problem.value = '';
    try {
        const done = await api.post('shop/orders', {
            ...form, request_key: key, subtotal: subtotal.value, discount: discount.value,
            ...(inTown.value && grab.value ? { delivery: 'grab', delivery_fee: fee.value, latitude: place.value.lat, longitude: place.value.lng } : {}),
            ...(inTown.value ? {} : { delivery: courier.value, delivery_fee: fee.value }),
            items: cart.items.map((i) => ({ product_id: i.id, quantity: i.quantity })),
        });
        key = newKey();
        try { sessionStorage.setItem('muoy-order', JSON.stringify(done)); } catch { /* shown from the history state below */ }
        await router.replace({ name: 'order-done', state: { order: JSON.stringify(done) } });
        cart.items = [];
        // Without a code on the website they pay in the chat. The order is saved, so coming back shows it. Same tab: phones block new ones after waiting for the server.
        const chat = done.payment === 'telegram' && telegramOrder(done);
        if (chat) location.href = chat;
    } catch (e) {
        errors.value = e.errors ?? {};
        problem.value = e.message;
        if (errors.value.items) refresh().catch(() => {});
        if (errors.value.discount || errors.value.items) askDiscount();
        if (errors.value.delivery_fee) loadShop().catch(() => {});
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <div class="mx-auto max-w-7xl px-4 pt-8 sm:px-6">
        <h1 class="text-3xl">កន្ត្រក</h1>

        <div v-if="!cart.items.length" class="py-20 text-center">
            <p class="text-soft">មិនទាន់មានទំនិញក្នុងកន្ត្រកទេ</p>
            <RouterLink :to="{ name: 'shop' }" class="btn btn-dark mt-5">មើលទំនិញ</RouterLink>
        </div>

        <div v-else class="mt-6 grid items-start gap-8 lg:grid-cols-[1.3fr_1fr] lg:gap-12">
            <ul class="divide-y divide-line border-y border-line">
                <li v-for="i in cart.items" :key="i.id" class="flex gap-4 py-4">
                    <RouterLink :to="{ name: 'product', params: { id: i.id } }" class="w-22 shrink-0 sm:w-26"><ProductImage :src="i.image" :icon="i.icon" :alt="i.name" class="rounded-lg" /></RouterLink>
                    <div class="flex min-w-0 flex-1 flex-col">
                        <RouterLink :to="{ name: 'product', params: { id: i.id } }" class="line-clamp-2 leading-relaxed hover:underline">{{ i.name }}</RouterLink>
                        <p class="num text-[15px] text-soft">{{ usd(i.price) }}</p>
                        <PromoNote :item="i" :promo="promo" />
                        <p v-if="!i.available" class="text-[15px] font-medium text-bad">អស់ស្តុក ឬលែងលក់ — សូមដកចេញ</p>
                        <div class="mt-auto flex flex-wrap items-center gap-x-3 pt-2">
                            <div class="flex items-center rounded-lg border border-line">
                                <button type="button" class="icon-btn" :disabled="i.quantity <= 1" :class="i.quantity <= 1 && 'opacity-40'" :aria-label="`បន្ថយ ${i.name}`" @click="change(i, -1)"><Icon name="minus" /></button>
                                <span class="num w-8 text-center font-medium" aria-live="polite">{{ i.quantity }}</span>
                                <button type="button" class="icon-btn" :disabled="i.quantity >= MAX_QUANTITY" :aria-label="`បន្ថែម ${i.name}`" @click="change(i, 1)"><Icon name="plus" /></button>
                            </div>
                            <button type="button" class="icon-btn hover:text-bad" :aria-label="`ដក ${i.name} ចេញ`" @click="remove(i)"><Icon name="trash" /></button>
                            <b class="num ml-auto text-lg">{{ usd(lineTotal(i)) }}</b>
                        </div>
                    </div>
                </li>
            </ul>

            <form class="panel space-y-4 p-5 sm:p-6" @submit.prevent="order">
                <h2 class="text-xl">ព័ត៌មានដឹកជញ្ជូន</h2>
                <FormField v-slot="{ id }" label="ឈ្មោះ" :error="errors.name"><input :id="id" v-model="form.name" class="field" autocomplete="name" maxlength="100" required></FormField>
                <FormField v-slot="{ id }" label="លេខទូរស័ព្ទ" :error="errors.phone"><input :id="id" v-model="form.phone" type="tel" class="field num" autocomplete="tel" maxlength="20" placeholder="012 345 678" required></FormField>
                <fieldset>
                    <legend class="label">ដឹកទៅ</legend>
                    <div class="grid grid-cols-2 gap-2">
                        <label v-for="(text, k) in AREAS" :key="k" class="flex min-h-12 cursor-pointer items-center justify-center rounded-lg border px-2 text-[15px] font-medium has-focus-visible:outline-2" :class="form.area === k ? 'border-ink bg-ink text-white' : 'border-line'">
                            <input v-model="form.area" type="radio" name="area" :value="k" class="sr-only">{{ text }}
                        </label>
                    </div>
                </fieldset>
                <template v-if="inTown">
                    <label class="flex min-h-14 cursor-pointer items-center gap-3 rounded-lg border px-4 py-2 has-focus-visible:outline-2" :class="grab ? 'border-ink bg-ink text-white' : 'border-line'">
                        <input v-model="grab" type="checkbox" class="sr-only">
                        <Icon :name="grab ? 'check' : 'send'" />
                        <span class="min-w-0 flex-1"><b class="block font-medium">Delivery by Grab</b><span class="block text-sm" :class="grab ? 'text-white/75' : 'text-soft'">គិតថ្លៃតាមចម្ងាយពីហាង</span></span>
                        <b v-if="quote && !quote.tooFar" class="num">{{ usd(quote.usd) }}</b>
                    </label>
                    <div v-if="grab" id="place">
                        <p class="label">ទីតាំងទទួលទំនិញ</p>
                        <MapField v-model="place" :from="shopPlace()" title="ទីតាំងទទួលទំនិញ">
                            <template #default="{ place: at }"><GrabFee v-if="grabQuote(at)" :quote="grabQuote(at)" /></template>
                        </MapField>
                        <GrabFee v-if="quote" :quote="quote" class="mt-2" />
                        <p v-else-if="place" class="mt-2 text-[15px] text-soft">ហាងនឹងប្រាប់ថ្លៃដឹក បន្ទាប់ពីទទួលការបញ្ជាទិញ។</p>
                        <p v-if="errors.latitude && !place" class="mt-1 text-sm text-bad" role="alert">{{ errors.latitude }}</p>
                    </div>
                    <FormField v-slot="{ id }" :label="grab ? 'ផ្ទះលេខ ឬចំណុចសម្គាល់ (មិនចាំបាច់)' : 'អាសយដ្ឋាន (មិនចាំបាច់)'" :hint="grab ? '' : 'ទុកទទេ បើអ្នកមកយកនៅហាង'" :error="errors.address"><input :id="id" v-model="form.address" class="field" maxlength="255" placeholder="ឧ. ផ្ទះលេខ 25 ជិតផ្សារ"></FormField>
                </template>
                <fieldset v-if="!inTown">
                    <legend class="label">ដឹកតាម</legend>
                    <div class="grid grid-cols-2 gap-2">
                        <label v-for="(name, key) in COURIERS" :key="key" class="flex min-h-14 cursor-pointer flex-col items-center justify-center rounded-lg border px-2 py-1.5 text-center text-[15px] font-medium has-focus-visible:outline-2" :class="courier === key ? 'border-ink bg-ink text-white' : 'border-line'">
                            <input v-model="courier" type="radio" name="courier" :value="key" class="sr-only">{{ name }}
                            <span v-if="price(key) !== null" class="num text-sm font-normal" :class="courier === key ? 'text-white/75' : 'text-soft'">{{ price(key) ? usd(price(key)) : 'ឥតគិតថ្លៃ' }}</span>
                        </label>
                    </div>
                </fieldset>
                <FormField v-if="!inTown" v-slot="{ id }" label="អាសយដ្ឋាន" :error="errors.address"><textarea :id="id" v-model="form.address" rows="2" class="field" autocomplete="street-address" maxlength="255" placeholder="ផ្ទះ ផ្លូវ ភូមិ សង្កាត់ ក្រុង/ខេត្ត" required /></FormField>
                <FormField v-slot="{ id }" label="កំណត់ចំណាំ (មិនចាំបាច់)" :error="errors.note"><input :id="id" v-model="form.note" class="field" maxlength="255"></FormField>

                <dl class="num space-y-1 border-t border-line pt-4">
                    <div class="flex justify-between"><dt>តម្លៃទំនិញ</dt><dd>{{ usd(subtotal) }}</dd></div>
                    <div v-if="discount" class="flex justify-between font-medium text-good"><dt>បញ្ចុះតម្លៃ {{ percent }}%</dt><dd>−{{ usd(discount) }}</dd></div>
                    <p v-if="percent && cart.items.some((i) => i.offer)" class="text-sm text-soft">អ្នកមានបញ្ចុះតម្លៃ {{ percent }}% ដូច្នេះមិនរាប់ Promotion ទេ</p>
                    <div class="flex justify-between gap-4"><dt>ថ្លៃដឹក</dt><dd class="text-right">{{ feeText }}</dd></div>
                    <div class="flex items-baseline justify-between text-xl font-bold"><dt>សរុប</dt><dd>{{ usd(total) }}</dd></div>
                    <div class="text-right text-soft">{{ khr(total) }}</div>
                </dl>

                <p v-if="problem" class="rounded-lg bg-bad-bg px-3 py-2 text-[15px] text-bad" role="alert">{{ problem }}</p>
                <p v-else-if="blocked" class="rounded-lg bg-bad-bg px-3 py-2 text-[15px] text-bad">មានទំនិញអស់ស្តុកក្នុងកន្ត្រក។ សូមដកវាចេញសិន។</p>
                <button class="btn btn-dark min-h-13 w-full text-lg" :disabled="busy || blocked || quote?.tooFar"><Icon v-if="!shop.settings.pay_online" name="send" />{{ busy ? 'កំពុងផ្ញើ…' : shop.settings.pay_online ? 'បញ្ជាទិញ និងបង់ប្រាក់' : 'បញ្ជាទិញតាម Telegram' }}</button>
                <p v-if="shop.settings.pay_online" class="text-[15px]">បន្ទាប់មក QR នឹងបង្ហាញ ដោយមានចំនួនប្រាក់ស្រាប់។</p>
                <p v-else class="text-[15px]">Telegram នឹងបើក ដោយមានការបញ្ជាទិញសរសេរឱ្យស្រាប់។ ចុច <b>Send</b> ហើយបង់ប្រាក់ជាមួយហាងនៅទីនោះ។</p>
                <p class="text-sm text-soft">ពេលបញ្ជាទិញ អ្នកយល់ព្រមតាម <RouterLink :to="{ name: 'returns' }" class="link">គោលការណ៍ប្ដូរ និងសងប្រាក់</RouterLink> និង <RouterLink :to="{ name: 'privacy' }" class="link">ឯកជនភាព</RouterLink>។</p>
            </form>
        </div>
    </div>
</template>
