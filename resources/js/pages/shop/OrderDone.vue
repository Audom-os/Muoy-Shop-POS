<script setup>
import { computed, onBeforeUnmount, ref } from 'vue';
import api from '../../api';
import Icon from '../../components/Icon.vue';
import { deliveryText, isPayway, mapUrl, ORDER_PAYMENTS, usd } from '../../format';
import { PAYWAY } from '../../payway';
import { shop, toast } from '../../store';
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
const amount = computed(() => order.value?.total.toFixed(2));
// Gone as soon as the shop has answered, so nobody pays twice.
const payway = computed(() => (progress.value === 'new' && isPayway(order.value.payment) && shop.settings.payway_link) || null);

const looks = {
    new: ['check', 'bg-good-bg text-good', 'បានផ្ញើការបញ្ជាទិញ'],
    confirmed: ['check', 'bg-good-bg text-good', 'ហាងបានបញ្ជាក់ហើយ'],
    paid: ['check', 'bg-good-bg text-good', 'ហាងទទួលប្រាក់ហើយ'],
    cancelled: ['close', 'bg-bad-bg text-bad', 'ការបញ្ជាទិញត្រូវបានបោះបង់'],
};

// Follows the shop's answer while the page is in view.
let timer;
async function follow() {
    if (!order.value?.request_key || ['paid', 'cancelled'].includes(progress.value)) return clearInterval(timer);
    if (document.visibilityState !== 'visible') return;
    const now = await api.get(`shop/orders/${order.value.request_key}`).catch(() => null);
    if (!now) return;
    order.value = now;
    try { sessionStorage.setItem('muoy-order', JSON.stringify(now)); } catch { /* the page still shows it */ }
}
follow();
timer = setInterval(follow, 20000);
document.addEventListener('visibilitychange', follow);
onBeforeUnmount(() => {
    clearInterval(timer);
    document.removeEventListener('visibilitychange', follow);
});

async function copyAmount() {
    try {
        await navigator.clipboard.writeText(amount.value);
        toast(`បានចម្លង ${amount.value}`);
    } catch {
        toast(`សូមវាយ ${amount.value} ដោយខ្លួនឯង`, true);
    }
}

const telegram = computed(() => telegramOrder(order.value));
const inChat = computed(() => progress.value === 'new' && order.value.payment === 'telegram');
</script>

<template>
    <div class="mx-auto px-4 pt-8 sm:px-6" :class="payway ? 'max-w-xl lg:max-w-5xl' : 'max-w-xl'">
        <div v-if="!order" class="py-16 text-center">
            <p class="text-soft">គ្មានការបញ្ជាទិញសម្រាប់បង្ហាញទេ</p>
            <RouterLink :to="{ name: 'shop' }" class="btn btn-dark mt-5">មើលទំនិញ</RouterLink>
        </div>
        <template v-else>
            <header class="flex items-center gap-4" aria-live="polite">
                <span class="flex size-12 shrink-0 items-center justify-center rounded-full" :class="looks[progress][1]"><Icon :name="looks[progress][0]" class="size-7" /></span>
                <div class="min-w-0">
                    <h1 class="text-2xl">{{ inChat && telegram ? 'នៅសល់មួយជំហានទៀត' : looks[progress][2] }}</h1>
                    <p class="text-[15px] text-soft"><b class="num text-ink">{{ order.order_no }}</b> ·
                        <template v-if="progress === 'cancelled'">សូមទាក់ទងហាង បើអ្នកមានសំណួរ ឬបានបង់ប្រាក់រួច។</template>
                        <template v-else-if="progress === 'paid'">ហាងកំពុងរៀបចំទំនិញជូនអ្នក។</template>
                        <template v-else-if="progress === 'confirmed'">បង់ប្រាក់ពេលទទួលទំនិញ។</template>
                        <template v-else-if="payway">នៅសល់តែបង់ប្រាក់។</template>
                        <template v-else-if="inChat && telegram">សូមផ្ញើសារក្នុង Telegram ដើម្បីបង់ប្រាក់ជាមួយហាង។</template>
                        <template v-else>ហាងនឹងទាក់ទងទៅលេខ <span class="num">{{ order.phone }}</span>{{ order.payment === 'transfer' ? ' និងផ្ញើ QR បង់ប្រាក់' : '' }}។</template>
                    </p>
                </div>
            </header>

            <section v-if="inChat && telegram" class="panel mt-6 p-5 sm:p-6">
                <a :href="telegram" class="btn btn-dark flex min-h-13 w-full text-lg"><Icon name="send" />ផ្ញើតាម Telegram</a>
                <p class="mt-3 text-[15px] text-soft">បានផ្ញើរួចហើយ? មិនបាច់ចុចម្ដងទៀតទេ។ ទំព័រនេះនឹងប្រាប់អ្នក ពេលហាងទទួលការបញ្ជាទិញ។</p>
            </section>

            <div class="mt-6 grid items-start gap-5" :class="payway && 'lg:grid-cols-[1.15fr_1fr] lg:gap-8'">
                <section v-if="payway" class="panel p-5 sm:p-6">
                    <div class="flex items-center gap-2.5">
                        <img v-if="PAYWAY[order.payment]?.icon" :src="`/images/pay/${PAYWAY[order.payment].icon}`" alt="" class="size-10 rounded-lg">
                        <h2 class="text-lg">បង់ប្រាក់តាម {{ ORDER_PAYMENTS[order.payment][0] }}</h2>
                    </div>
                    <div class="mt-4 flex items-center justify-between gap-3 rounded-lg bg-mist py-3 pr-3 pl-4">
                        <span><span class="block text-sm text-soft">ចំនួនត្រូវបង់</span><b class="num text-3xl leading-tight">{{ usd(order.total) }}</b></span>
                        <button type="button" class="btn btn-line" :aria-label="`ចម្លង ${amount}`" @click="copyAmount">ចម្លង</button>
                    </div>
                    <a :href="payway" target="_blank" rel="noopener" class="btn btn-dark mt-3 flex min-h-13 w-full text-lg" @click="copyAmount">បង់ប្រាក់ឥឡូវនេះ</a>
                    <p class="mt-3 text-[15px] text-soft">ទំព័រ ABA នឹងបើក។ ចំនួនប្រាក់ត្រូវបានចម្លងឱ្យស្រាប់ គ្រាន់តែ <b class="text-ink">Paste</b> ក្នុងប្រអប់ Amount ឬវាយ <b class="num text-ink">{{ amount }}</b>។</p>
                    <div v-if="telegram" class="mt-5 border-t border-line pt-5">
                        <p class="mb-2 text-[15px]">បង់រួចហើយ? ផ្ញើរូបបញ្ជាក់មកហាង៖</p>
                        <a :href="telegram" target="_blank" rel="noopener" class="btn btn-line w-full"><Icon name="send" />ផ្ញើតាម Telegram</a>
                    </div>
                </section>

                <section class="panel p-5 sm:p-6">
                    <h2 class="mb-3 text-lg">ការបញ្ជាទិញរបស់អ្នក</h2>
                    <ul class="space-y-2">
                        <li v-for="(i, n) in order.items" :key="n" class="num flex justify-between gap-4"><span>{{ i.product_name }} <span class="text-soft">× {{ i.quantity }}</span></span><span>{{ usd(i.line_total) }}</span></li>
                    </ul>
                    <dl class="num mt-4 space-y-1 border-t border-line pt-4">
                        <div class="flex justify-between gap-4"><dt>ថ្លៃដឹក</dt><dd class="text-right">{{ order.delivery_fee === null ? 'ហាងនឹងប្រាប់ដោយឡែក' : order.delivery_fee ? usd(order.delivery_fee) : 'ឥតគិតថ្លៃ' }}</dd></div>
                        <div class="flex justify-between text-xl font-bold"><dt>សរុប</dt><dd>{{ usd(order.total) }}</dd></div>
                    </dl>
                    <dl class="mt-4 space-y-2 border-t border-line pt-4 text-[15px]">
                        <div><dt class="text-sm text-soft">អ្នកទទួល</dt><dd class="wrap-break-word">{{ order.name }} · <span class="num">{{ order.phone }}</span></dd></div>
                        <div><dt class="text-sm text-soft">ដឹកទៅ {{ deliveryText(order) }}</dt><dd class="wrap-break-word">{{ order.address }}</dd><dd v-if="mapUrl(order)"><a :href="mapUrl(order)" target="_blank" rel="noopener" class="link">មើលលើផែនទី</a></dd></div>
                        <div v-if="!payway"><dt class="text-sm text-soft">បង់ប្រាក់</dt><dd>{{ ORDER_PAYMENTS[order.payment][0] }}</dd></div>
                    </dl>
                    <a v-if="telegram && !payway && !inChat" :href="telegram" target="_blank" rel="noopener" class="btn mt-5 w-full" :class="progress === 'new' ? 'btn-dark' : 'btn-line'"><Icon name="send" />ទាក់ទងហាងតាម Telegram</a>
                </section>
            </div>
            <p class="mt-6 text-center"><RouterLink :to="{ name: 'shop' }" class="link">ទិញបន្តទៀត</RouterLink></p>
        </template>
    </div>
</template>
