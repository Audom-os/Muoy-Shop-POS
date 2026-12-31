<script setup>
import { computed } from 'vue';
import ProductImage from './ProductImage.vue';

/** The colours (or models) of one item, each shown by its own photo. */
const props = defineProps({ options: { type: Array, required: true }, selected: { type: Number, required: true } });
defineEmits(['pick']);

const label = (o) => o.variant || o.sku;
const now = computed(() => props.options.find((o) => o.id === props.selected));
</script>

<template>
    <fieldset>
        <legend class="mb-2">ជ្រើសពណ៌ / ម៉ូដ៖ <b>{{ label(now) }}</b></legend>
        <div class="grid grid-cols-[repeat(auto-fill,minmax(5.5rem,1fr))] gap-2">
            <button v-for="o in options" :key="o.id" type="button" class="group rounded-lg text-center" :aria-pressed="o.id === selected" @click="$emit('pick', o.id)">
                <span class="relative block overflow-hidden rounded-lg border-2 transition-colors" :class="o.id === selected ? 'border-ink' : 'border-line group-hover:border-neutral-500'">
                    <ProductImage :src="o.images[0]" :icon="o.category.icon" :class="!o.in_stock && 'opacity-50'" />
                    <span v-if="!o.in_stock" class="absolute inset-x-0 bottom-0 bg-white/90 text-xs font-medium">អស់ស្តុក</span>
                </span>
                <span class="mt-1 line-clamp-2 text-sm leading-normal" :class="o.id === selected ? 'font-medium' : 'text-soft'">{{ label(o) }}</span>
            </button>
        </div>
    </fieldset>
</template>
