<script setup>
import { ORDER_STATUSES, STATUSES } from '../format';

defineProps({ status: { type: String, required: true } });
const look = { paid: 'bg-good-bg text-good', done: 'bg-good-bg text-good', unpaid: 'bg-warn-bg text-warn', new: 'bg-warn-bg text-warn', cancelled: 'bg-mist text-soft line-through' };
</script>

<template>
    <span class="inline-block rounded px-2 py-0.5 text-sm font-medium whitespace-nowrap" :class="look[status]">{{ STATUSES[status] ?? ORDER_STATUSES[status] }}</span>
</template>
