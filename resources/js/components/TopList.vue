<script setup>
import { computed, ref } from 'vue';
import { usd } from '../format';
import ProductImage from './ProductImage.vue';

/** What sold best, first to last, with a bar as long as its share of the first one. */
const props = defineProps({
    title: { type: String, required: true },
    rows: { type: Array, required: true },
    by: { type: String, required: true }, // 'revenue' or 'qty'
    photos: Boolean,
    profit: Boolean,
    opens: Boolean, // a line can be pressed
});
defineEmits(['open']);
const SHORT = 10;
const all = ref(false);
const shown = computed(() => (all.value ? props.rows : props.rows.slice(0, SHORT)));
const top = computed(() => Math.max(...props.rows.map((r) => r[props.by]), 0));
const width = (row) => `${top.value > 0 ? Math.max(0, (row[props.by] / top.value) * 100) : 0}%`;
</script>

<template>
    <section class="panel">
        <h2 class="px-5 pt-5 pb-2 text-lg">{{ title }}</h2>
        <ol class="divide-y divide-line">
            <li v-for="(r, i) in shown" :key="r.name">
                <component :is="opens ? 'button' : 'div'" :type="opens ? 'button' : undefined" class="flex w-full items-center gap-3 px-5 py-3 text-left" :class="opens && 'hover:bg-mist'" @click="opens && $emit('open', r.name)">
                    <span class="num w-6 shrink-0 text-center" :class="i < 3 ? 'text-lg font-bold' : 'text-soft'">{{ i + 1 }}</span>
                    <ProductImage v-if="photos" :src="r.image" class="size-12 shrink-0 rounded-lg" />
                    <span class="block min-w-0 flex-1">
                        <span class="flex items-baseline justify-between gap-3"><span class="wrap-break-word">{{ r.name }}</span><b class="num shrink-0">{{ by === 'qty' ? r.qty : usd(r.revenue) }}</b></span>
                        <span class="my-1.5 block h-1.5 rounded-full bg-mist" aria-hidden="true"><span class="block h-full rounded-full bg-ink" :style="{ width: width(r) }" /></span>
                        <span class="num flex flex-wrap justify-between gap-x-3 text-sm text-soft"><span>{{ by === 'qty' ? usd(r.revenue) : `លក់បាន ${r.qty}` }}</span><span v-if="profit" :class="r.profit < 0 && 'text-bad'">{{ r.profit < 0 ? 'ខាត' : 'ចំណេញ' }} {{ usd(Math.abs(r.profit)) }}</span></span>
                    </span>
                </component>
            </li>
        </ol>
        <button v-if="rows.length > SHORT" type="button" class="min-h-12 w-full border-t border-line text-[15px] font-medium hover:bg-mist" :aria-expanded="all" @click="all = !all">{{ all ? 'បង្ហាញតិចវិញ' : `បង្ហាញទាំង ${rows.length}` }}</button>
    </section>
</template>
