<script setup>
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import api from '../../api';
import Icon from '../../components/Icon.vue';
import Modal from '../../components/Modal.vue';
import ProductImage from '../../components/ProductImage.vue';
import StatusBadge from '../../components/StatusBadge.vue';
import { AREAS, dateTime, isPayway, khr, ORDER_PAYMENTS, PAYMENTS, usd } from '../../format';
import { checkOrders } from '../../newOrders';
import { toast, toastError } from '../../store';

const route = useRoute();
const order = ref(null);
const error = ref('');
const dialog = ref(null); // 'accept' | 'cancel'
const method = ref('');
const busy = ref(false);
const methods = { ...PAYMENTS, cod: 'បង់ពេលទទួល' };

api.get(`admin/orders/${route.params.id}`).then((o) => { order.value = o; method.value = o.payment === 'cod' ? 'cod' : isPayway(o.payment) ? 'aba' : ''; }).catch((e) => { error.value = e.message; });

const short = (item) => order.value.status === 'new' && (!item.product || item.product.stock < item.quantity);
const anyShort = computed(() => order.value.items.some(short));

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
            <template v-if="order.status === 'new'">
                <button type="button" class="btn btn-dark" @click="dialog = 'accept'"><Icon name="check" />ទទួលការបញ្ជាទិញ</button>
                <button type="button" class="btn btn-bad ml-auto" @click="dialog = 'cancel'">បោះបង់</button>
            </template>
        </div>

        <article class="panel p-5 sm:p-7">
            <header class="flex items-start justify-between gap-4">
                <div><h2 class="num text-xl">{{ order.order_no }}</h2><p class="num text-sm text-soft">{{ dateTime(order.created_at) }}</p></div>
                <StatusBadge :status="order.status" />
            </header>

            <dl class="mt-5 grid gap-4 rounded-lg bg-mist p-4 sm:grid-cols-2">
                <div><dt class="text-sm text-soft">អតិថិជន</dt><dd class="font-medium wrap-break-word">{{ order.name }}</dd><dd><a :href="`tel:${order.phone}`" class="link num">{{ order.phone }}</a></dd></div>
                <div><dt class="text-sm text-soft">ដឹកទៅ {{ AREAS[order.area] }}</dt><dd class="wrap-break-word">{{ order.address }}</dd></div>
                <div><dt class="text-sm text-soft">ចង់បង់ប្រាក់</dt><dd>{{ ORDER_PAYMENTS[order.payment][0] }}</dd></div>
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
            <form class="space-y-4" @submit.prevent="act('accept', { payment_method: method }, 'បានបង្កើតវិក្កយបត្រ')">
                <p v-if="anyShort" class="rounded-lg bg-bad-bg px-3 py-2 text-[15px] text-bad">ស្តុកក្នុងបញ្ជីមិនគ្រប់ទេ។ សូមពិនិត្យថាមានទំនិញពិតមែន។</p>
                <p class="num flex items-baseline justify-between"><span>ត្រូវទទួល</span><b class="text-2xl">{{ usd(order.total) }}</b></p>
                <fieldset>
                    <legend class="label">ប្រាក់បានចូលតាម</legend>
                    <div class="grid grid-cols-2 gap-2">
                        <label v-for="(text, key) in methods" :key="key" class="flex min-h-12 cursor-pointer items-center justify-center rounded-lg border px-2 text-[15px] font-medium has-focus-visible:outline-2" :class="method === key ? 'border-ink bg-ink text-white' : 'border-line'">
                            <input v-model="method" type="radio" name="method" :value="key" class="sr-only">{{ text }}
                        </label>
                    </div>
                </fieldset>
                <p v-if="isPayway(order.payment) && method === 'aba'" class="rounded-lg bg-warn-bg px-3 py-2 text-[15px] text-warn">ភ្ញៀវវាយចំនួនប្រាក់ដោយខ្លួនឯង។ សូមផ្ទៀងផ្ទាត់ចំនួនក្នុង ABA សិន។</p>
                <p class="text-[15px] text-soft">{{ method === 'cod' ? 'វិក្កយបត្រនឹងនៅជា «មិនទាន់បង់» រហូតដល់អ្នកចុច «ទទួលប្រាក់»។' : 'សូមពិនិត្យថាប្រាក់ចូលពិតមែន មុនចុច។' }} ស្តុកនឹងកាត់ភ្លាម។</p>
                <button class="btn btn-dark w-full" :disabled="busy || !method">បង្កើតវិក្កយបត្រ</button>
            </form>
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
