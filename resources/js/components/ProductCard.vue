<script setup>
import { computed } from 'vue';
import { usd } from '../format';
import { PROMO } from '../promo';
import { vReveal } from '../reveal';
import ProductImage from './ProductImage.vue';

const props = defineProps({ product: { type: Object, required: true } });
// One card stands for every colour, so the colour is left out of the name.
const name = computed(() => (props.product.options_count > 1 ? props.product.title : props.product.name));
</script>

<template>
    <RouterLink v-reveal :to="{ name: 'product', params: { id: product.id } }" class="group block">
        <div class="relative">
            <ProductImage :src="product.images[0]" :icon="product.category.icon" :alt="name" class="rounded-lg [&>*]:transition-transform [&>*]:duration-500 [&>*]:ease-out group-hover:[&>*]:scale-106" />
            <span v-if="!product.in_stock" class="absolute top-2.5 left-2.5 rounded bg-white px-2 py-0.5 text-sm font-medium">អស់ស្តុក</span>
            <span v-else-if="product.sale_price != null" class="absolute top-2.5 left-2.5 rounded bg-bad px-2 py-0.5 text-sm font-medium text-white">
                -{{ Math.round((1 - product.sale_price / product.price) * 100) }}%
            </span>
            <span v-if="product.buy2get1" class="absolute bottom-2.5 left-2.5 rounded bg-ink px-2 py-0.5 text-sm font-medium text-white">{{ PROMO }}</span>
        </div>
        <p class="mt-3 line-clamp-2 text-[15px] leading-relaxed group-hover:underline group-hover:underline-offset-4">{{ name }}</p>
        <p v-if="product.options_count > 1" class="num text-sm text-soft">មាន {{ product.options_count }} ពណ៌ / ម៉ូដ</p>
        <p v-if="product.price_from != null" class="num mt-0.5 text-lg font-bold"><span class="text-sm font-normal text-soft">ចាប់ពី</span> {{ usd(product.price_from) }}</p>
        <p v-else class="num mt-0.5 flex flex-wrap items-baseline gap-x-2">
            <span class="text-lg font-bold">{{ usd(product.sale_price ?? product.price) }}</span>
            <s v-if="product.sale_price != null" class="text-sm text-soft">{{ usd(product.price) }}</s>
        </p>
    </RouterLink>
</template>
