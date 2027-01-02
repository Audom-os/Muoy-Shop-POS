<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import api from '../../api';
import Icon from '../../components/Icon.vue';
import OrderPay from '../../components/OrderPay.vue';
import Receipt from '../../components/Receipt.vue';
import { deliveryText, mapUrl, orderPayment, usd } from '../../format';
import { telegramOrder } from '../../telegram';

function last() {
    try {
        return JSON.parse(sessionStorage.getItem('muoy-order') ?? history.state?.order);
    } catch {
        return null;
    }
}
const order = ref(last());
const progress = computed(() => order.value?.progress ?? 'new');

const looks = {
    new: ['check', 'bg-good-bg text-good', 'បានផ្ញើការបញ្ជាទិញ'],
    confirmed: ['check', 'bg-good-bg text-good', 'ហាងបានបញ្ជាក់ហើយ'],
    paid: ['check', 'bg-good-bg text-good', 'ហាងទទួលប្រាក់ហើយ'],
    paying: ['cart', 'bg-ink text-white', 'ស្កេនដើម្បីបង់ប្រាក់'],
    cancelled: ['close', 'bg-bad-bg text-bad', 'ការបញ្ជាទិញត្រូវបានបោះបង់'],
};

const isNew = computed(() => progress.value === 'new');
const paying = computed(() => isNew.value && order.value.payment === 'khqr');
const look = computed(() => looks[paying.value ? 'paying' : progress.value]);
const open = ref(true); // a code is on the screen

// Follows the shop's answer while the page is in view: closely while the customer is paying.
let timer;
let since = Date.now(); // a page that stays open must not keep the server awake
function back() {
    since = Date.now();
    follow();
}
async function follow() {
    if (!order.value?.request_key || ['paid', 'cancelled'].includes(progress.value)) return clearInterval(timer);
    if (document.visibilityState !== 'visible' || Date.now() - since > 20 * 60000) return;
    const now = await api.get(`shop/orders/${order.value.request_key}`).catch(() => null);
    if (!now) return;
    order.value = now;
    try { sessionStorage.setItem('muoy-order', JSON.stringify(now)); } catch { /* the page still shows it */ }
}
follow();
for (const event of ['visibilitychange', 'pointerdown']) document.addEventListener(event, back);
watch(() => paying.value && open.value, (close) => { clearInterval(timer); timer = setInterval(follow, close ? 3000 : 20000); }, { immediate: true });
onBeforeUnmount(() => {
    clearInterval(timer);
    for (const event of ['visibilitychange', 'pointerdown']) document.removeEventListener(event, back);
});

// The invoice takes the place of the code, at the top.
watch(progress, (now) => { if (now === 'paid') window.scrollTo({ top: 0 }); });

const print = () => window.print();
const telegram = computed(() => telegramOrder(order.value));
</script>

<template>
    <div class="mx-auto max-w-xl px-4 pt-8 sm:px-6 print:p-0">
        <div v-if="!order" class="py-16 text-center">
            <p class="text-soft">គ្មានការបញ្ជាទិញសម្រាប់បង្ហាញទេ</p>
            <RouterLink :to="{ name: 'shop' }" class="btn btn-dark mt-5">មើលទំនិញ</RouterLink>
        </div>
        <template v-else>
            <header class="no-print flex items-center gap-4" aria-live="polite">
                <span class="flex size-12 shrink-0 items-center justify-center rounded-full" :class="look[1]"><Icon :name="look[0]" class="size-7" /></span>
                <div class="min-w-0">
                    <h1 class="text-2xl">{{ isNew && telegram && !paying ? 'នៅសល់មួយជំហានទៀត' : look[2] }}</h1>
                    <p class="text-[15px] text-soft"><b class="num text-ink">{{ order.order_no }}</b> ·
                        <template v-if="progress === 'cancelled'">សូមទាក់ទងហាង បើអ្នកមានសំណួរ ឬបានបង់ប្រាក់រួច។</template>
                        <template v-else-if="progress === 'paid'">ហាងកំពុងរៀបចំទំនិញជូនអ្នក។</template>
                        <template v-else-if="progress === 'confirmed'">បង់ប្រាក់ពេលទទួលទំនិញ។</template>
                        <template v-else-if="paying">បង់រួច វិក្កយបត្រនឹងបង្ហាញនៅទីនេះ។</template>
                        <template v-else-if="telegram">សូមផ្ញើសារក្នុង Telegram ដើម្បីបង់ប្រាក់ជាមួយហាង។</template>
                        <template v-else>ហាងនឹងទាក់ទងទៅលេខ <span class="num">{{ order.phone }}</span>។</template>
                    </p>
                </div>
            </header>

            <OrderPay v-if="paying" v-model:open="open" :order="order" class="mt-6" />
            <section v-else-if="isNew && telegram" class="panel mt-6 p-5 sm:p-6">
                <a :href="telegram" class="btn btn-dark flex min-h-13 w-full text-lg"><Icon name="send" />ផ្ញើតាម Telegram</a>
                <p class="mt-3 text-[15px] text-soft">បានផ្ញើរួចហើយ? មិនបាច់ចុចម្ដងទៀតទេ។ ទំព័រនេះនឹងប្រាប់អ្នក ពេលហាងទទួលការបញ្ជាទិញ។</p>
            </section>

            <section v-if="order.invoice" class="mt-6" aria-label="វិក្កយបត្រ">
                <div class="mx-auto w-fit max-w-full border border-line bg-white p-5 shadow-md print:border-0 print:p-0 print:shadow-none"><Receipt :sale="order.invoice" :order="order" /></div>
                <button type="button" class="no-print btn btn-line mx-auto mt-4 flex" @click="print"><Icon name="print" />បោះពុម្ព ឬរក្សាទុកជា PDF</button>
            </section>

            <!-- While the customer is paying there is only the code. What they ordered is one tap away. -->
            <component :is="paying ? 'details' : 'section'" class="no-print panel mt-6 p-5 sm:p-6">
                <summary v-if="paying" class="cursor-pointer font-medium">មើលការបញ្ជាទិញរបស់អ្នក</summary>
                <h2 v-else class="mb-3 text-lg">ការបញ្ជាទិញរបស់អ្នក</h2>
                <template v-if="!order.invoice">
                <ul class="space-y-2" :class="paying && 'mt-4'">
                    <li v-for="(i, n) in order.items" :key="n" class="num flex justify-between gap-4"><span>{{ i.product_name }} <span class="text-soft">× {{ i.quantity }}<template v-if="i.free_quantity"> (ថែម {{ i.free_quantity }})</template></span></span><span>{{ usd(i.line_total) }}</span></li>
                </ul>
                <dl class="num mt-4 space-y-1 border-t border-line pt-4">
                    <div v-if="order.discount" class="flex justify-between gap-4 text-good"><dt>បញ្ចុះតម្លៃ {{ order.discount_percent }}%</dt><dd>−{{ usd(order.discount) }}</dd></div>
                    <div class="flex justify-between gap-4"><dt>ថ្លៃដឹក</dt><dd class="text-right">{{ order.delivery_fee === null ? 'ហាងនឹងប្រាប់ដោយឡែក' : order.delivery_fee ? usd(order.delivery_fee) : 'ឥតគិតថ្លៃ' }}</dd></div>
                    <div class="flex justify-between text-xl font-bold"><dt>សរុប</dt><dd>{{ usd(order.total) }}</dd></div>
                </dl>
                </template>
                <dl class="mt-4 space-y-2 border-t border-line pt-4 text-[15px]">
                    <div><dt class="text-sm text-soft">អ្នកទទួល</dt><dd class="wrap-break-word">{{ order.name }} · <span class="num">{{ order.phone }}</span></dd></div>
                    <div><dt class="text-sm text-soft">ដឹកទៅ {{ deliveryText(order) }}</dt><dd class="wrap-break-word">{{ order.address }}</dd><dd v-if="mapUrl(order)"><a :href="mapUrl(order)" target="_blank" rel="noopener" class="link">មើលលើផែនទី</a></dd></div>
                    <div><dt class="text-sm text-soft">បង់ប្រាក់</dt><dd>{{ orderPayment(order) }}</dd></div>
                </dl>
                <a v-if="telegram && !paying && !isNew" :href="telegram" target="_blank" rel="noopener" class="btn btn-line mt-5 w-full"><Icon name="send" />ទាក់ទងហាងតាម Telegram</a>
            </component>
            <a v-if="telegram && paying" :href="telegram" target="_blank" rel="noopener" class="btn btn-line mt-4 w-full"><Icon name="send" />មានសំណួរ? ផ្ញើតាម Telegram</a>
            <p class="no-print mt-6 text-center"><RouterLink :to="{ name: 'shop' }" class="link">ទិញបន្តទៀត</RouterLink></p>
        </template>
    </div>
</template>
