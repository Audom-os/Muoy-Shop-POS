<script setup>
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import api from '../../api';
import FormField from '../../components/FormField.vue';
import Icon from '../../components/Icon.vue';
import Modal from '../../components/Modal.vue';
import ProductImage from '../../components/ProductImage.vue';
import StatusBadge from '../../components/StatusBadge.vue';
import { dateTime, deliveryText, isPayway, khr, mapUrl, ORDER_PAYMENTS, PAYMENTS, usd } from '../../format';
import { onLive } from '../../live';
import { checkOrders } from '../../newOrders';
import { shop, toast, toastError } from '../../store';
import { telegramTo } from '../../telegram';

const route = useRoute();
const order = ref(null);
const error = ref('');
const dialog = ref(null); // 'accept' | 'cancel' | 'khqr'
const method = ref('');
const busy = ref(false);
const fee = ref(''); // only asked when the website could not tell it
const methods = { ...PAYMENTS, cod: 'បង់ពេលទទួលទំនិញ' };
const groups = [['ប្រាក់ចូលហើយតាម', ['aba', 'cash']], ['ឬមិនទាន់បង់', ['cod']]];
// What the customer's choice means at the till. Without a clear choice, whoever takes the order picks.
const expected = computed(() => (order.value.payment === 'cod' ? 'cod' : isPayway(order.value.payment) ? 'aba' : ''));
const due = computed(() => Math.round((order.value.total + Number(fee.value || 0)) * 100) / 100);

api.get(`admin/orders/${route.params.id}`).then((o) => { order.value = o; method.value = expected.value; }).catch((e) => { error.value = e.message; });
// Somebody else, or the Telegram bot, may settle it meanwhile. An open window is left alone.
onLive('admin', async () => {
    const now = order.value && await api.get(`admin/orders/${order.value.id}`).catch(() => null);
    if (now && !dialog.value && !busy.value) order.value = now;
});

const unpaid = computed(() => order.value.status === 'new' || order.value.sale?.status === 'unpaid');
const short = (item) => order.value.status === 'new' && (!item.product || item.product.stock < item.quantity);
const anyShort = computed(() => order.value.items.some(short));

async function copyMessage() {
    try {
        await navigator.clipboard.writeText(order.value.customer_message);
        toast('បានចម្លងសារ');
    } catch {
        toast('មិនអាចចម្លងបានទេ', true);
    }
}

async function act(action, data, done) {
    busy.value = true;
    try {
        order.value = await api.post(`admin/orders/${order.value.id}/${action}`, data);
        dialog.value = null;
        toast(done);
        checkOrders();
    } catch (e) {
        toastError(e);
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <p v-if="error" class="py-20 text-center text-bad">{{ error }}</p>
    <p v-else-if="!order" class="py-20 text-center text-soft">កំពុងផ្ទុក…</p>
    <div v-else class="mx-auto max-w-2xl">
        <div class="mb-4 flex flex-wrap gap-2">
            <RouterLink :to="{ name: 'orders' }" class="btn btn-line"><Icon name="back" />ការបញ្ជាទិញ</RouterLink>
            <RouterLink v-if="order.sale" :to="{ name: 'sale', params: { id: order.sale.id } }" class="btn btn-line"><Icon name="receipt" />{{ order.sale.invoice_no }}</RouterLink>
            <button v-if="unpaid && shop.settings.shop_khqr" type="button" class="btn btn-line" @click="dialog = 'khqr'">QR បង់ប្រាក់</button>
            <template v-if="order.status === 'new'">
                <button type="button" class="btn btn-dark" @click="dialog = 'accept'"><Icon name="check" />ទទួលការបញ្ជាទិញ</button>
                <button type="button" class="btn btn-bad ml-auto" @click="dialog = 'cancel'">បោះបង់</button>
            </template>
        </div>

        <section v-if="order.customer_message" class="panel mb-4 p-5">
            <p v-if="order.customer_told_at" class="flex items-center gap-2 text-good"><Icon name="check" />បានផ្ញើសារបញ្ជាក់ទៅភ្ញៀវក្នុង Telegram ហើយ</p>
            <template v-else>
                <h2 class="text-lg">ផ្ញើសារបញ្ជាក់ទៅភ្ញៀវ</h2>
                <p class="mt-1 text-[15px] text-soft">Telegram របស់អ្នកនឹងបើក ដោយមានសារសរសេរស្រាប់។ ចុច Send។</p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <a :href="telegramTo(order.phone, order.customer_message)" target="_blank" rel="noopener" class="btn btn-dark"><Icon name="send" />បើក Telegram</a>
                    <button type="button" class="btn btn-line" @click="copyMessage">ចម្លងសារ</button>
                </div>
                <p class="mt-2 text-sm text-soft">បើ Telegram រកលេខភ្ញៀវមិនឃើញ សូមចម្លងសារ ហើយដាក់ក្នុង chat ជាមួយភ្ញៀវ។</p>
            </template>
        </section>

        <article class="panel p-5 sm:p-7">
            <header class="flex items-start justify-between gap-4">
                <div><h2 class="num text-xl">{{ order.order_no }}</h2><p class="num text-sm text-soft">{{ dateTime(order.created_at) }}</p></div>
                <StatusBadge :status="order.status" />
            </header>

            <dl class="mt-5 grid gap-4 rounded-lg bg-mist p-4 sm:grid-cols-2">
                <div><dt class="text-sm text-soft">អតិថិជន</dt><dd class="font-medium wrap-break-word">{{ order.name }}</dd><dd><a :href="`tel:${order.phone}`" class="link num">{{ order.phone }}</a></dd></div>
                <div><dt class="text-sm text-soft">ដឹកទៅ {{ deliveryText(order) }}</dt><dd class="wrap-break-word">{{ order.address }}</dd><dd v-if="mapUrl(order)"><a :href="mapUrl(order)" target="_blank" rel="noopener" class="link">បើកផែនទី</a></dd></div>
                <div><dt class="text-sm text-soft">បង់ប្រាក់</dt><dd>{{ ORDER_PAYMENTS[order.payment][0] }}</dd></div>
                <div v-if="order.note"><dt class="text-sm text-soft">កំណត់ចំណាំ</dt><dd class="wrap-break-word">{{ order.note }}</dd></div>
            </dl>

            <ul class="mt-5 divide-y divide-line border-y border-line">
                <li v-for="i in order.items" :key="i.id" class="flex items-center gap-3 py-3">
                    <ProductImage :src="i.product?.images?.[0]" class="w-14 shrink-0 rounded-lg" />
                    <span class="min-w-0 flex-1">
                        <span class="block">{{ i.product_name }}</span>
                        <span class="num block text-[15px] text-soft">{{ usd(i.unit_price) }} × {{ i.quantity }}</span>
                        <span v-if="short(i)" class="num block text-sm font-medium text-bad">{{ i.product ? `ស្តុកមាន ${i.product.stock}` : 'ទំនិញត្រូវបានលុប' }}</span>
                    </span>
                    <b class="num">{{ usd(i.line_total) }}</b>
                </li>
            </ul>

            <dl class="num mt-4 ml-auto max-w-72 space-y-1">
                <div class="flex justify-between"><dt>តម្លៃទំនិញ</dt><dd>{{ usd(order.subtotal) }}</dd></div>
                <div class="flex justify-between"><dt>ថ្លៃដឹក</dt><dd>{{ order.delivery_fee === null ? 'មិនទាន់កំណត់' : usd(order.delivery_fee) }}</dd></div>
                <div class="flex items-baseline justify-between text-xl font-bold"><dt>សរុប</dt><dd>{{ usd(order.total) }}</dd></div>
                <div class="text-right text-soft">{{ khr(order.total) }}</div>
            </dl>
        </article>
        <p v-if="order.user" class="mt-3 text-center text-[15px] text-soft">ដោះស្រាយដោយ {{ order.user.name }}</p>

        <Modal v-if="dialog === 'accept'" title="ទទួលការបញ្ជាទិញ" @close="dialog = null">
            <form class="space-y-4" @submit.prevent="act('accept', { payment_method: method, delivery_fee: fee === '' ? null : fee }, 'បានបង្កើតវិក្កយបត្រ')">
                <p v-if="anyShort" class="rounded-lg bg-bad-bg px-3 py-2 text-[15px] text-bad">ស្តុកក្នុងបញ្ជីមិនគ្រប់ទេ។ សូមពិនិត្យថាមានទំនិញពិតមែន។</p>

                <div class="num rounded-lg bg-mist px-4 py-3">
                    <p class="flex items-baseline justify-between gap-3"><span>ត្រូវទទួល</span><b class="text-3xl leading-tight">{{ usd(due) }}</b></p>
                    <p class="mt-1 text-[15px] text-soft">{{ order.name }} <template v-if="order.payment === 'telegram'">បង់ប្រាក់ជាមួយហាងតាម Telegram</template><template v-else>ជ្រើសបង់តាម <b class="text-ink">{{ ORDER_PAYMENTS[order.payment][0] }}</b></template></p>
                </div>

                <FormField v-if="order.delivery_fee === null" v-slot="{ id }" label="ថ្លៃដឹក ($)" hint="ទុកទទេ បើភ្ញៀវបង់ឱ្យអ្នកដឹកផ្ទាល់"><input :id="id" v-model="fee" type="number" min="0" max="1000" step="0.01" inputmode="decimal" class="field num"></FormField>

                <fieldset v-for="[title, keys] in groups" :key="title">
                    <legend class="label">{{ title }}</legend>
                    <div class="grid gap-2" :class="keys.length > 1 && 'grid-cols-2'">
                        <label v-for="key in keys" :key="key" class="flex min-h-12 cursor-pointer items-center justify-center rounded-lg border px-2 text-center text-[15px] font-medium has-focus-visible:outline-2" :class="method === key ? 'border-ink bg-ink text-white' : 'border-line'">
                            <input v-model="method" type="radio" name="method" :value="key" class="sr-only">{{ methods[key] }}
                        </label>
                    </div>
                </fieldset>

                <p v-if="method && expected && method !== expected" class="rounded-lg bg-warn-bg px-3 py-2 text-[15px] text-warn">ភ្ញៀវជ្រើស {{ ORDER_PAYMENTS[order.payment][0] }} តែអ្នកជ្រើស {{ methods[method] }}។ សូមពិនិត្យម្ដងទៀត។</p>
                <p v-else-if="method === 'aba' && isPayway(order.payment)" class="rounded-lg bg-warn-bg px-3 py-2 text-[15px] text-warn">បើក app ធនាគារ ហើយពិនិត្យថា <b class="num">{{ usd(due) }}</b> ចូលពិតមែន។ ភ្ញៀវវាយចំនួនដោយខ្លួនឯង។</p>
                <button class="btn btn-dark min-h-13 w-full text-lg" :disabled="busy || !method">{{ busy ? 'កំពុងរក្សាទុក…' : !method ? 'ជ្រើសវិធីបង់ប្រាក់សិន' : method === 'cod' ? 'បញ្ជាក់ — មិនទាន់បង់' : `បានទទួល ${usd(due)} ហើយ` }}</button>
                <p class="text-center text-sm text-soft">វិក្កយបត្រនឹងចេញ ហើយស្តុកនឹងកាត់ភ្លាម</p>
            </form>
        </Modal>
        <Modal v-if="dialog === 'khqr'" title="QR បង់ប្រាក់" @close="dialog = null">
            <img :src="`/api/admin/orders/${order.id}/khqr`" :alt="`KHQR ${usd(order.total)}`" width="907" height="1280" class="mx-auto h-auto w-full max-w-72 border border-line">
            <a :href="`/api/admin/orders/${order.id}/khqr`" :download="`${order.order_no}.png`" class="btn btn-dark mt-4 flex w-full">ទាញយករូប</a>
            <p class="mt-2 text-center text-sm text-soft">ចំនួនប្រាក់មានក្នុង QR ស្រាប់។ ប្រើបាន 24 ម៉ោង។</p>
        </Modal>
        <Modal v-if="dialog === 'cancel'" title="បោះបង់ការបញ្ជាទិញនេះ?" @close="dialog = null">
            <p>ស្តុក និងរបាយការណ៍មិនប្រែប្រួលទេ។ មិនអាចត្រឡប់វិញបានឡើយ។</p>
            <div class="mt-5 flex justify-end gap-2">
                <button type="button" class="btn btn-line" @click="dialog = null">មិនបោះបង់</button>
                <button type="button" class="btn btn-bad" :disabled="busy" @click="act('cancel', null, 'បានបោះបង់ការបញ្ជាទិញ')">បោះបង់ការបញ្ជាទិញ</button>
            </div>
        </Modal>
    </div>
</template>
