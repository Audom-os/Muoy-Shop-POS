<script setup>
import { ref } from 'vue';
import { daysAgo, isoDay } from '../format';

/** Which days a page is about: a button for the usual ones, or any two dates. The slot is for a button beside them. */
const props = defineProps({ first: { type: String, default: 'ថ្ងៃនេះ' } }); // the button that is meant when two stand for the same dates
const from = defineModel('from', { type: String, required: true });
const to = defineModel('to', { type: String, required: true });

const today = isoDay();
const now = new Date();
const presets = [
    ['ថ្ងៃនេះ', today, today],
    ['ម្សិលមិញ', daysAgo(1), daysAgo(1)],
    ['7 ថ្ងៃ', daysAgo(6), today],
    ['ខែនេះ', `${today.slice(0, 8)}01`, today],
    ['ខែមុន', isoDay(new Date(now.getFullYear(), now.getMonth() - 1, 1)), isoDay(new Date(now.getFullYear(), now.getMonth(), 0))],
    ['ឆ្នាំនេះ', `${today.slice(0, 4)}-01-01`, today],
];
// By name: on 1 January today, this month and this year are the same dates.
const fits = presets.filter(([, a, b]) => a === from.value && b === to.value).map(([name]) => name);
const picked = ref(fits.includes(props.first) ? props.first : fits[0] ?? null);

function pick([name, a, b]) {
    picked.value = name;
    from.value = a;
    to.value = b;
}
</script>

<template>
    <div class="grid grid-cols-3 items-center gap-2 sm:flex sm:flex-wrap">
        <button v-for="p in presets" :key="p[0]" type="button" class="btn px-2 sm:px-4" :class="picked === p[0] ? 'btn-dark' : 'btn-line'" :aria-pressed="picked === p[0]" @click="pick(p)">{{ p[0] }}</button>
        <div class="col-span-3 grid grid-cols-2 items-center gap-2 sm:flex sm:flex-wrap lg:ml-auto">
            <input v-model="from" type="date" class="field sm:w-auto" :max="to" aria-label="ពីថ្ងៃ" @input="picked = null"><span class="max-sm:hidden">–</span><input v-model="to" type="date" class="field sm:w-auto" :min="from" aria-label="ដល់ថ្ងៃ" @input="picked = null">
            <slot />
        </div>
    </div>
</template>
