<script setup>
import { computed } from 'vue';
import { changeFor, dateTime, invoiceMoney, khr, paymentText, riel, toRiel, usd } from '../format';
import { addressText, shop } from '../store';

/** order: from the website, whose customer paid the delivery together with the goods. */
const props = defineProps({ sale: { type: Object, required: true }, order: { type: Object, default: null } });
const at = computed(() => props.sale.exchange_rate ?? undefined);
const money = computed(() => invoiceMoney(props.sale));
const change = computed(() => (props.sale.in_riel
    ? riel(Math.max(0, props.sale.received_khr - toRiel(props.sale.total, at.value)))
    : usd(changeFor(props.sale.total, props.sale.received_usd, props.sale.received_khr, at.value).usd)));
</script>

<template>
    <div class="receipt num bg-white text-ink">
        <img src="/images/logo-full.png" :alt="shop.settings.shop_name" class="mx-auto w-28">
        <p class="mt-1 text-center">{{ shop.settings.phone }}<br v-if="addressText">{{ addressText }}</p>

        <div class="mt-2 border-t border-dashed border-ink pt-2">
            <p class="flex flex-wrap justify-between gap-x-2"><span>{{ sale.invoice_no }}</span><span>{{ dateTime(sale.sold_at) }}</span></p>
            <p v-if="sale.customer">អតិថិជន៖ {{ sale.customer.name }}</p>
        </div>

        <ul class="my-2 space-y-1 border-y border-dashed border-ink py-2">
            <li v-for="i in sale.items" :key="i.id">
                {{ i.product_name }}
                <span class="flex justify-between"><span>{{ i.quantity }} × {{ money.text(i.unit_price) }}<template v-if="i.free_quantity"> (ថែម {{ i.free_quantity }})</template></span><span>{{ money.text(i.line_total) }}</span></span>
                <span v-if="i.discount > 0" class="flex justify-between"><span>បញ្ចុះតម្លៃ</span><span>-{{ money.text(i.discount) }}</span></span>
            </li>
        </ul>

        <p v-if="money.onAll > 0" class="flex justify-between"><span>{{ money.onItems ? 'បញ្ចុះសរុប' : 'បញ្ចុះតម្លៃ' }}</span><span>-{{ money.text(money.onAll) }}</span></p>
        <p v-if="money.rounding" class="flex justify-between"><span>បង្គត់</span><span>{{ riel(money.rounding) }}</span></p>
        <p class="flex justify-between text-base font-bold"><span>សរុប</span><span>{{ money.total }}</span></p>
        <p v-if="money.other" class="text-right">{{ money.other }}</p>
        <template v-if="order?.delivery_fee">
            <p class="flex justify-between"><span>ថ្លៃដឹក</span><span>{{ money.text(order.delivery_fee) }}</span></p>
            <p class="flex justify-between font-bold"><span>បានបង់</span><span>{{ sale.in_riel ? khr(order.total, at) : usd(order.total) }}</span></p>
        </template>

        <template v-if="sale.received_usd !== null && sale.received_usd !== undefined">
            <p class="flex justify-between"><span>ប្រាក់ទទួល</span><span>{{ [sale.received_usd > 0 && usd(sale.received_usd), sale.received_khr > 0 && riel(sale.received_khr)].filter(Boolean).join(' + ') || usd(0) }}</span></p>
            <p class="flex justify-between"><span>ប្រាក់អាប់</span><span>{{ change }}</span></p>
        </template>
        <p v-else class="flex justify-between"><span>បង់ប្រាក់</span><span>{{ paymentText(sale) }}</span></p>
        <p class="mt-3 text-center">សូមអរគុណ!</p>
    </div>
</template>
