<script setup>
import { computed, defineAsyncComponent, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import api from '../../api';
import FormField from '../../components/FormField.vue';
import Icon from '../../components/Icon.vue';
import PaymentChoice from '../../components/PaymentChoice.vue';
import ProductImage from '../../components/ProductImage.vue';
import { AREAS, khr, usd } from '../../format';
import { grabQuote, MAX_KM, shopPlace } from '../../grab';
import { payOnWebsite, paywayMethods } from '../../payway';
import { cart, lineTotal, MAX_QUANTITY, refresh, remove, subtotal } from '../../shopCart';
import { loadShop, shop, toastError } from '../../store';
import { telegramOrder } from '../../telegram';

const MapPicker = defineAsyncComponent(() => import('../../components/MapPicker.vue'));
const router = useRouter();
const form = reactive({ name: '', phone: '', area: 'siem_reap', address: '', payment: paywayMethods.value[0] ?? 'transfer', note: '' });
const errors = ref({});
const problem = ref('');
const busy = ref(false);
// One key per order: if the answer gets lost and the customer taps again, the shop still gets one order.
const newKey = () => [...crypto.getRandomValues(new Uint8Array(16))].map((b) => b.toString(16).padStart(2, '0')).join('')
    .replace(/(.{8})(.{4})(.{4})(.{4})(.{12})/, '$1-$2-$3-$4-$5');
let key = newKey();

refresh().catch(toastError);
// A page left open since before the shop was on the map would not know the fee.
if (shop.ready && !shopPlace()) loadShop().catch(() => {});

// In town the customer marks the place on a map, and can have Grab bring it for a fee by distance.
const place = ref(null);
const grab = ref(false);
const inTown = computed(() => form.area === 'siem_reap');
const quote = computed(() => (inTown.value && grab.value ? grabQuote(place.value) : null));
const fee = computed(() => {
    if (inTown.value && grab.value) return quote.value && !quote.value.tooFar ? quote.value.usd : null;
    const value = shop.settings[`delivery_${form.area}`];
    return value === '' || value == null ? null : Number(value);
});
const feeText = computed(() => {
    if (fee.value !== null) return fee.value ? usd(fee.value) : 'ឥតគិតថ្លៃ';
    return inTown.value && grab.value && shopPlace() && !place.value ? 'ជ្រើសទីតាំងលើផែនទី' : 'ហាងនឹងប្រាប់';
});
const total = computed(() => Math.round((subtotal.value + (fee.value ?? 0)) * 100) / 100);
const blocked = computed(() => cart.items.some((i) => !i.available));

function change(item, by) {
    item.quantity = Math.min(MAX_QUANTITY, Math.max(1, item.quantity + by));
}

async function order() {
    if (inTown.value && !place.value && (grab.value || !form.address.trim())) {
        errors.value = { latitude: [grab.value ? 'សូមចុចលើផែនទី ត្រង់កន្លែងទទួលទំនិញ' : 'សូមចុចទីតាំងលើផែនទី ឬសរសេរអាសយដ្ឋាន'] };
        document.getElementById('place')?.scrollIntoView({ block: 'center' });
        return;
    }
    busy.value = true;
    errors.value = {};
    problem.value = '';
    try {
        const done = await api.post('shop/orders', {
            ...form, payment: payOnWebsite.value ? form.payment : undefined, request_key: key, subtotal: subtotal.value,
            ...(inTown.value && place.value ? { latitude: place.value.lat, longitude: place.value.lng } : {}),
            ...(inTown.value && grab.value ? { delivery: 'grab', delivery_fee: fee.value } : {}),
            items: cart.items.map((i) => ({ product_id: i.id, quantity: i.quantity })),
        });
        key = newKey();
        try { sessionStorage.setItem('muoy-order', JSON.stringify(done)); } catch { /* shown from the history state below */ }
        await router.replace({ name: 'order-done', state: { order: JSON.stringify(done) } });
        cart.items = [];
        // The order is saved, so coming back shows it. Same tab: phones block new ones after waiting for the server.
        const chat = done.payment === 'telegram' && telegramOrder(done);
        if (chat) location.href = chat;
    } catch (e) {
        errors.value = e.errors ?? {};
        problem.value = e.message;
        if (errors.value.items) refresh().catch(() => {});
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
                    <div id="place">
                        <p class="label">ទីតាំងទទួលទំនិញ</p>
                        <p class="mb-2 text-sm text-soft">ចុចលើផែនទី ត្រង់កន្លែងទទួលទំនិញ</p>
                        <MapPicker v-model="place" :from="shopPlace()" label="ទីតាំងទទួលទំនិញ" />
                        <p v-if="quote?.tooFar" class="mt-2 rounded-lg bg-bad-bg px-3 py-2 text-[15px] text-bad" role="alert">ចម្ងាយ {{ quote.km }} km ឆ្ងាយពេកសម្រាប់ Grab (អតិបរមា {{ MAX_KM }} km)។ សូមជ្រើស «តាមខេត្ត»។</p>
                        <dl v-else-if="quote" class="num mt-2 flex flex-wrap items-center justify-between gap-x-4 gap-y-2 rounded-lg bg-mist px-4 py-3" aria-live="polite">
                            <div><dt class="text-sm text-soft">ចម្ងាយពីហាង</dt><dd class="font-medium">≈ {{ quote.km }} km</dd></div>
                            <div class="text-right"><dt class="text-sm text-soft">ថ្លៃ Grab</dt><dd><b class="text-lg">{{ usd(quote.usd) }}</b> <span class="text-soft">· {{ quote.riel.toLocaleString('en-US') }} ៛</span></dd></div>
                            <div class="flex w-full items-baseline justify-between gap-4 border-t border-line pt-2"><dt>ទំនិញ + ដឹក</dt><dd><b class="text-lg">{{ usd(total) }}</b></dd></div>
                        </dl>
                        <p v-else-if="grab && place" class="mt-2 text-[15px] text-soft">ហាងនឹងប្រាប់ថ្លៃដឹក បន្ទាប់ពីទទួលការបញ្ជាទិញ។</p>
                        <p v-if="errors.latitude && !place" class="mt-1 text-sm text-bad" role="alert">{{ errors.latitude[0] }}</p>
                    </div>
                    <FormField v-slot="{ id }" label="ផ្ទះលេខ ឬចំណុចសម្គាល់ (មិនចាំបាច់)" :error="errors.address"><input :id="id" v-model="form.address" class="field" maxlength="255" placeholder="ឧ. ទល់មុខវត្ត របងពណ៌ស"></FormField>
                </template>
                <FormField v-else v-slot="{ id }" label="អាសយដ្ឋាន" :error="errors.address"><textarea :id="id" v-model="form.address" rows="2" class="field" autocomplete="street-address" maxlength="255" placeholder="ផ្ទះ ផ្លូវ ភូមិ សង្កាត់ ក្រុង/ខេត្ត" required /></FormField>
                <PaymentChoice v-if="payOnWebsite" v-model="form.payment" />
                <FormField v-slot="{ id }" label="កំណត់ចំណាំ (មិនចាំបាច់)" :error="errors.note"><input :id="id" v-model="form.note" class="field" maxlength="255"></FormField>

                <dl class="num space-y-1 border-t border-line pt-4">
                    <div class="flex justify-between"><dt>តម្លៃទំនិញ</dt><dd>{{ usd(subtotal) }}</dd></div>
                    <div class="flex justify-between gap-4"><dt>ថ្លៃដឹក</dt><dd class="text-right">{{ feeText }}</dd></div>
                    <div class="flex items-baseline justify-between text-xl font-bold"><dt>សរុប</dt><dd>{{ usd(total) }}</dd></div>
                    <div class="text-right text-soft">{{ khr(total) }}</div>
                </dl>

                <p v-if="problem" class="rounded-lg bg-bad-bg px-3 py-2 text-[15px] text-bad" role="alert">{{ problem }}</p>
                <p v-else-if="blocked" class="rounded-lg bg-bad-bg px-3 py-2 text-[15px] text-bad">មានទំនិញអស់ស្តុកក្នុងកន្ត្រក។ សូមដកវាចេញសិន។</p>
                <button class="btn btn-dark min-h-13 w-full text-lg" :disabled="busy || blocked || quote?.tooFar"><Icon v-if="!payOnWebsite" name="send" />{{ busy ? 'កំពុងផ្ញើ…' : payOnWebsite ? 'បញ្ជាទិញ' : 'បញ្ជាទិញតាម Telegram' }}</button>
                <p v-if="!payOnWebsite" class="text-[15px]">Telegram នឹងបើក ដោយមានការបញ្ជាទិញសរសេរឱ្យស្រាប់។ ចុច <b>Send</b> ហើយបង់ប្រាក់ជាមួយហាងនៅទីនោះ។</p>
                <p class="text-sm text-soft">ពេលបញ្ជាទិញ អ្នកយល់ព្រមតាម <RouterLink :to="{ name: 'returns' }" class="link">គោលការណ៍ប្ដូរ និងសងប្រាក់</RouterLink> និង <RouterLink :to="{ name: 'privacy' }" class="link">ឯកជនភាព</RouterLink>។</p>
            </form>
        </div>
    </div>
</template>
