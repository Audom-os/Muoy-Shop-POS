<script setup>
import { computed } from 'vue';
import Icon from '../../components/Icon.vue';
import { AREAS, isPayway, ORDER_PAYMENTS, usd } from '../../format';
import { PAYWAY } from '../../payway';
import { shop, toast } from '../../store';

function last() {
    try {
        return JSON.parse(history.state?.order ?? sessionStorage.getItem('muoy-order'));
    } catch {
        return null;
    }
}
const order = last();
const amount = order?.total.toFixed(2);
const payway = computed(() => (order && isPayway(order.payment) && shop.settings.payway_link) || null);

async function copyAmount() {
    try {
        await navigator.clipboard.writeText(amount);
        toast('បានចម្លងចំនួនប្រាក់');
    } catch {
        toast(`សូមវាយ ${amount} ដោយខ្លួនឯង`, true);
    }
}

// Opens Telegram with the order already typed, so the shop can answer there.
const telegram = computed(() => {
    const url = shop.settings.telegram;
    if (!url || !order) return null;
    const text = [
        `សួស្ដី! ខ្ញុំបានបញ្ជាទិញ ${order.order_no}`,
        ...order.items.map((i) => `• ${i.product_name} × ${i.quantity} = ${usd(i.line_total)}`),
        `សរុប ${usd(order.total)} · ${ORDER_PAYMENTS[order.payment][0]}`,
        `${order.name} · ${order.phone}`,
    ].join('\n');
    return `${url}${url.includes('?') ? '&' : '?'}text=${encodeURIComponent(text)}`;
});
</script>

<template>
    <div class="mx-auto max-w-xl px-4 pt-12 sm:px-6">
        <div v-if="!order" class="py-16 text-center">
            <p class="text-soft">គ្មានការបញ្ជាទិញសម្រាប់បង្ហាញទេ</p>
            <RouterLink :to="{ name: 'shop' }" class="btn btn-dark mt-5">មើលទំនិញ</RouterLink>
        </div>
        <template v-else>
            <div class="text-center">
                <span class="mx-auto flex size-14 items-center justify-center rounded-full bg-good-bg text-good"><Icon name="check" class="size-8" /></span>
                <h1 class="mt-4 text-2xl">ហាងទទួលបានការបញ្ជាទិញហើយ</h1>
                <p class="num mt-1 text-lg font-medium">{{ order.order_no }}</p>
                <p class="mt-2 text-soft">ហាងនឹងទាក់ទងទៅលេខ <b class="num text-ink">{{ order.phone }}</b> ដើម្បីបញ្ជាក់{{ order.payment === 'transfer' ? ' និងផ្ញើ QR បង់ប្រាក់' : '' }}។</p>

                <section v-if="payway" class="panel mt-6 p-5 text-left">
                    <h2 class="flex items-center gap-2.5 text-lg"><img v-if="PAYWAY[order.payment]?.icon" :src="`/images/pay/${PAYWAY[order.payment].icon}`" alt="" class="size-10 rounded-lg">បង់ប្រាក់តាម {{ ORDER_PAYMENTS[order.payment][0] }}</h2>
                    <ol class="mt-2 list-decimal space-y-3 pl-5">
                        <li>ចម្លងចំនួនប្រាក់<button type="button" class="btn btn-line num mt-1 flex w-full justify-between text-lg" :aria-label="`ចម្លង ${amount} ដុល្លារ`" @click="copyAmount"><b>{{ usd(order.total) }}</b><span class="text-[15px]">ចម្លង</span></button></li>
                        <li>បើកទំព័រ ABA រួចដាក់ចំនួននោះក្នុងប្រអប់ Amount<a :href="payway" target="_blank" rel="noopener" class="btn btn-dark mt-1 flex min-h-12 w-full">បង់ប្រាក់</a></li>
                        <li>បង់រួច ផ្ញើរូបបញ្ជាក់ការបង់ប្រាក់មកហាងតាម Telegram</li>
                    </ol>
                    <p v-if="order.delivery_fee === null" class="mt-3 text-sm text-soft">ចំនួននេះមិនទាន់រួមថ្លៃដឹកទេ។ ហាងនឹងប្រាប់ថ្លៃដឹកដោយឡែក។</p>
                </section>
                <a v-if="telegram" :href="telegram" target="_blank" rel="noopener" class="btn mt-5 min-h-12 px-8" :class="payway ? 'btn-line w-full' : 'btn-dark'"><Icon name="send" />ផ្ញើទៅហាងតាម Telegram</a>
            </div>

            <div class="panel mt-8 p-5">
                <ul class="space-y-2">
                    <li v-for="(i, n) in order.items" :key="n" class="num flex justify-between gap-4"><span>{{ i.product_name }} <span class="text-soft">× {{ i.quantity }}</span></span><span>{{ usd(i.line_total) }}</span></li>
                </ul>
                <dl class="num mt-4 space-y-1 border-t border-line pt-4">
                    <div class="flex justify-between"><dt>ថ្លៃដឹក</dt><dd>{{ order.delivery_fee === null ? 'ហាងនឹងប្រាប់' : order.delivery_fee ? usd(order.delivery_fee) : 'ឥតគិតថ្លៃ' }}</dd></div>
                    <div class="flex justify-between text-xl font-bold"><dt>សរុប</dt><dd>{{ usd(order.total) }}</dd></div>
                </dl>
                <p class="mt-4 border-t border-line pt-4 text-[15px]">{{ order.name }} · {{ AREAS[order.area] }}<br>{{ order.address }}<br><span class="text-soft">{{ ORDER_PAYMENTS[order.payment][0] }}</span></p>
            </div>
            <p class="mt-6 text-center"><RouterLink :to="{ name: 'shop' }" class="link">ទិញបន្តទៀត</RouterLink></p>
        </template>
    </div>
</template>
