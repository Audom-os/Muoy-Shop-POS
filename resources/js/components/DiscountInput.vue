<script setup>
import { ref } from 'vue';

/** A discount typed in as % or as dollars. */
defineProps({ id: { type: String, default: undefined }, max: { type: Number, required: true }, label: { type: String, default: undefined } }); // max: in dollars
const amount = defineModel('amount', { type: [Number, String], default: '' });
const unit = defineModel('unit', { type: String, default: '%' });
const box = ref(null);

/** 10% must not turn into $10 by one tap, so the number is typed again. */
function change(to) {
    if (unit.value !== to) {
        unit.value = to;
        amount.value = '';
    }
    box.value.focus();
}
defineExpose({ focus: () => box.value.focus() });
</script>

<template>
    <span class="flex items-center gap-2">
        <input :id="id" ref="box" v-model="amount" type="number" min="0" :max="unit === '$' ? max : 100" :step="unit === '$' ? 0.01 : 0.5" inputmode="decimal" class="field num w-24 text-right" placeholder="0" :aria-label="label">
        <span class="flex shrink-0 overflow-hidden rounded-lg border border-line" role="group" aria-label="បញ្ចុះជា">
            <button v-for="u in ['%', '$']" :key="u" type="button" class="min-h-11 w-11 font-medium" :class="unit === u ? 'bg-ink text-white' : 'hover:bg-mist'" :aria-pressed="unit === u" @click="change(u)">{{ u }}</button>
        </span>
    </span>
</template>
