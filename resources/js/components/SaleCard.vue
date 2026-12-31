<script setup>
import { CHANNELS, dateTime, invoiceMoney, paymentText } from '../format';
import StatusBadge from './StatusBadge.vue';

defineProps({ sale: { type: Object, required: true } });
</script>

<template>
    <RouterLink :to="{ name: 'sale', params: { id: sale.id } }" class="card flex flex-col p-3 hover:border-ink sm:p-4">
        <span class="flex flex-wrap items-center justify-between gap-x-2 gap-y-1"><span class="num text-[15px] font-medium">{{ sale.invoice_no }}</span><StatusBadge :status="sale.status" /></span>
        <b class="num mt-2 text-xl sm:text-2xl" :class="sale.status === 'cancelled' && 'text-soft line-through'">{{ invoiceMoney(sale).total }}</b>
        <span class="mt-1 line-clamp-1 text-[15px]">{{ sale.customer?.name ?? 'អតិថិជនទូទៅ' }}</span>
        <span class="mt-auto pt-2 text-sm text-soft">
            <span class="block">{{ CHANNELS[sale.channel] }}<template v-if="sale.items_count"> · ចំនួន {{ sale.items_count }}</template></span>
            <span v-if="sale.status === 'paid'" class="block">{{ paymentText(sale) }}</span>
            <span class="num block">{{ dateTime(sale.sold_at) }}</span>
        </span>
    </RouterLink>
</template>
