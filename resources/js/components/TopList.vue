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
});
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
            <li v-for="(r, i) in shown" :key="r.name" class="flex items-center gap-3 px-5 py-3">
                <span class="num w-6 shrink-0 text-center" :class="i < 3 ? 'text-lg font-bold' : 'text-soft'">{{ i + 1 }}</span>
                <ProductImage v-if="photos" :src="r.image" class="size-12 shrink-0 rounded-lg" />
                <div class="min-w-0 flex-1">
                    <p class="flex items-baseline justify-between gap-3"><span class="wrap-break-word">{{ r.name }}</span><b class="num shrink-0">{{ by === 'qty' ? r.qty : usd(r.revenue) }}</b></p>
                    <div class="my-1.5 h-1.5 rounded-full bg-mist" aria-hidden="true"><div class="h-full rounded-full bg-ink" :style="{ width: width(r) }" /></div>
                    <p class="num flex flex-wrap justify-between gap-x-3 text-sm text-soft"><span>{{ by === 'qty' ? usd(r.revenue) : `លក់បាន ${r.qty}` }}</span><span v-if="profit" :class="r.profit < 0 && 'text-bad'">{{ r.profit < 0 ? 'ខាត' : 'ចំណេញ' }} {{ usd(Math.abs(r.profit)) }}</span></p>
                </div>
            </li>
        </ol>
        <button v-if="rows.length > SHORT" type="button" class="min-h-12 w-full border-t border-line text-[15px] font-medium hover:bg-mist" :aria-expanded="all" @click="all = !all">{{ all ? 'បង្ហាញតិចវិញ' : `បង្ហាញទាំង ${rows.length}` }}</button>
    </section>
</template>
