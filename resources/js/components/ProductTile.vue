<script setup>
import { usd } from '../format';
import ProductImage from './ProductImage.vue';
import PromoBadge from './PromoBadge.vue';

/** Tap-to-add product, used by the POS and the sale form. */
defineProps({ product: { type: Object, required: true }, quantity: { type: Number, default: 0 }, belowZero: Boolean });
defineEmits(['add']);
</script>

<template>
    <button type="button" class="relative flex flex-col overflow-hidden rounded-lg border bg-white text-left disabled:opacity-50" :class="quantity ? 'border-ink ring-1 ring-ink' : 'border-line hover:border-ink'" :disabled="product.stock < 1 && !belowZero" @click="$emit('add', product)">
        <span class="relative block w-full">
            <ProductImage :src="product.images?.[0]" :icon="product.category.icon" class="aspect-4/3! w-full" />
            <PromoBadge v-if="product.promotion?.is_active" :promo="product.promotion" class="absolute bottom-2 left-2 px-1.5! text-xs!" />
        </span>
        <span v-if="quantity" class="num absolute top-2 right-2 flex h-8 min-w-8 items-center justify-center rounded-lg bg-ink px-2 font-bold text-white">{{ quantity }}</span>
        <span class="flex w-full flex-1 flex-col p-2.5">
            <span class="line-clamp-2 flex-1 text-[15px] leading-relaxed">{{ product.name }}</span>
            <span class="num mt-1 flex flex-wrap items-baseline justify-between gap-x-2"><b>{{ usd(product.selling_price) }}</b><span class="text-sm" :class="product.stock <= product.low_stock ? 'text-warn' : 'text-soft'">{{ product.stock > 0 ? `សល់ ${product.stock}` : `អស់ស្តុក${product.stock < 0 ? ` (${product.stock})` : ''}` }}</span></span>
        </span>
    </button>
</template>
