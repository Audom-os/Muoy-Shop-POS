<script setup>
import { computed, ref } from 'vue';
import { shortDay, usd } from '../format';

/** Revenue per day. Long ranges are grouped by month so bars stay readable. */
const props = defineProps({ days: { type: Array, required: true } });
const active = ref(null);

const bars = computed(() => {
    if (props.days.length <= 62) return props.days.map((d) => ({ ...d, key: d.date, label: shortDay(d.date) }));
    const months = new Map();
    for (const d of props.days) {
        const key = d.date.slice(0, 7);
        const m = months.get(key) ?? { key, label: key.split('-').reverse().join('/'), revenue: 0, orders: 0 };
        m.revenue += d.revenue;
        m.orders += d.orders;
        months.set(key, m);
    }
    return [...months.values()];
});

const scale = computed(() => {
    const max = Math.max(...bars.value.map((b) => b.revenue), 1);
    const raw = max / 4;
    const unit = 10 ** Math.floor(Math.log10(raw));
    const step = [1, 2, 2.5, 5, 10].map((n) => n * unit).find((n) => n >= raw);
    const top = Math.ceil(max / step) * step;
    return { top, ticks: Array.from({ length: Math.round(top / step) + 1 }, (_, i) => i * step) };
});

const labelEvery = computed(() => Math.ceil(bars.value.length / 7));
const height = (value) => `${(value / scale.value.top) * 100}%`;
const tipSide = (i) => {
    const at = i / Math.max(bars.value.length - 1, 1);
    return at < 0.15 ? 'left-0' : at > 0.85 ? 'right-0' : 'left-1/2 -translate-x-1/2';
};
</script>

<template>
    <figure>
        <div class="flex h-56 gap-3 pt-3" @mouseleave="active = null">
            <div class="num relative w-10 shrink-0 text-right text-xs text-soft" aria-hidden="true">
                <span v-for="t in scale.ticks" :key="t" class="absolute right-0 translate-y-1/2 leading-none" :style="{ bottom: height(t) }">${{ t }}</span>
            </div>
            <div class="relative flex flex-1">
                <span v-for="t in scale.ticks" :key="t" class="pointer-events-none absolute inset-x-0 border-t" :class="t ? 'border-line/70' : 'border-neutral-400'" :style="{ bottom: height(t) }" />
                <div
                    v-for="(b, i) in bars" :key="b.key" class="relative flex h-full flex-1 items-end justify-center px-px focus-visible:outline-1"
                    tabindex="0" role="img" :aria-label="`${b.label}: ${usd(b.revenue)}, ${b.orders} វិក្កយបត្រ`"
                    @mouseenter="active = i" @focus="active = i" @blur="active = null"
                >
                    <span class="w-full max-w-6 rounded-t bg-ink transition-opacity" :class="active !== null && active !== i && 'opacity-35'" :style="{ height: height(b.revenue) }" />
                    <span v-if="active === i" class="num pointer-events-none absolute top-0 z-10 rounded-lg border border-line bg-white px-3 py-1.5 text-sm whitespace-nowrap shadow-md" :class="tipSide(i)">
                        <span class="block text-soft">{{ b.label }}</span>
                        <b>{{ usd(b.revenue) }}</b> · {{ b.orders }} វិក្កយបត្រ
                    </span>
                </div>
            </div>
        </div>
        <div class="num mt-2 ml-13 flex text-xs text-soft" aria-hidden="true">
            <span v-for="(b, i) in bars" :key="b.key" class="flex w-0 flex-1 justify-center"><span v-if="i % labelEvery === 0" class="whitespace-nowrap">{{ b.label }}</span></span>
        </div>
    </figure>
</template>
