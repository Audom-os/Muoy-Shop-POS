<script setup>
import { printer } from '../printer';
import Icon from './Icon.vue';
import SwitchMark from './SwitchMark.vue';

/** Whether receipts come out by themselves after a payment. Off for when the paper has run out. */
</script>

<template>
    <button type="button" role="switch" :aria-checked="printer.auto" class="flex min-h-12 w-full items-center gap-3 rounded-lg border border-line px-4 text-left text-[15px] font-medium hover:border-ink" @click="printer.auto = !printer.auto">
        <Icon name="print" /><span class="flex-1">បោះពុម្ពភ្លាម ពេលបង់រួច</span><SwitchMark :on="printer.auto" />
    </button>
</template>
