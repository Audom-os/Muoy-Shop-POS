<script setup>
import { computed } from 'vue';
import { usd } from '../format';
import { itemFacts } from '../itemFacts';
import { ownDiscount, priceOf } from '../posCart';
import ProductImage from './ProductImage.vue';
import PromoBadge from './PromoBadge.vue';

/** Tap-to-add item of the POS. One tile stands for all colours. Items without stock can be sold too. */
const props = defineProps({ product: { type: Object, required: true }, quantity: { type: Number, default: 0 } });
const f = computed(() => itemFacts(props.product, priceOf));
defineEmits(['add']);
</script>

<template>
    <button type="button" class="relative flex flex-col overflow-hidden rounded-lg border bg-white text-left" :class="quantity ? 'border-ink ring-1 ring-ink' : 'border-line hover:border-ink'" @click="$emit('add', product)">
        <span class="relative block w-full">
            <ProductImage :src="f.image" :icon="product.category.icon" class="aspect-4/3! w-full" />
            <PromoBadge v-if="product.promotion?.is_active && !ownDiscount" :promo="product.promotion" class="absolute bottom-2 left-2 px-1.5! text-xs!" />
        </span>
        <span v-if="quantity" class="num absolute top-2 right-2 flex h-8 min-w-8 items-center justify-center rounded-lg bg-ink px-2 font-bold text-white">{{ quantity }}</span>
        <span class="flex w-full flex-1 flex-col p-2.5">
            <span class="line-clamp-2 flex-1 text-[15px] leading-relaxed">{{ f.name }}</span>
            <span v-if="f.colours" class="num text-sm font-medium">{{ f.colours }} ពណ៌ / ម៉ូដ</span>
            <span class="num mt-1 flex flex-wrap items-baseline justify-between gap-x-2"><span><span v-if="f.from" class="text-sm text-soft">ចាប់ពី </span><b>{{ usd(f.price) }}</b></span><span class="text-sm" :class="f.tone ? 'text-warn' : 'text-soft'">{{ f.left }}</span></span>
        </span>
    </button>
</template>
