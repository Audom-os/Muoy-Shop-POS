<script setup>
import { usd } from '../format';
import { inCart } from '../posCart';
import Modal from './Modal.vue';
import ProductImage from './ProductImage.vue';

/** The till: which colour of an item goes into the cart. */
defineProps({ product: { type: Object, required: true } });
defineEmits(['close', 'pick']);
</script>

<template>
    <Modal :title="`${product.title} — ជ្រើសពណ៌`" wide @close="$emit('close')">
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <button v-for="c in product.colours" :key="c.id" type="button" class="relative flex flex-col overflow-hidden rounded-lg border bg-white text-left" :class="inCart(c.id) ? 'border-ink ring-1 ring-ink' : 'border-line hover:border-ink'" @click="$emit('pick', c)">
                <ProductImage :src="c.images?.[0]" :icon="product.category.icon" class="aspect-4/3! w-full" :class="c.stock <= 0 && 'opacity-50'" />
                <span v-if="inCart(c.id)" class="num absolute top-2 right-2 flex h-8 min-w-8 items-center justify-center rounded-lg bg-ink px-2 font-bold text-white">{{ inCart(c.id).quantity }}</span>
                <span class="flex w-full flex-1 flex-col p-2.5">
                    <span class="flex-1 text-[15px] leading-relaxed font-medium wrap-break-word">{{ c.variant || c.sku }}</span>
                    <span class="num mt-1 flex flex-wrap items-baseline justify-between gap-x-2"><b>{{ usd(c.selling_price) }}</b><span class="text-sm" :class="c.stock <= 0 ? 'text-bad' : c.stock <= c.low_stock ? 'text-warn' : 'text-soft'">{{ c.stock > 0 ? `សល់ ${c.stock}` : `អស់ស្តុក${c.stock < 0 ? ` (${c.stock})` : ''}` }}</span></span>
                </span>
            </button>
        </div>
    </Modal>
</template>
