<script setup>
import { computed, ref } from 'vue';
import { usd } from '../format';
import { inCart } from '../posCart';
import Icon from './Icon.vue';
import Modal from './Modal.vue';
import ProductImage from './ProductImage.vue';
import PromoBadge from './PromoBadge.vue';

/** How many pieces of one item go into the cart of the POS. It opens with what the cart holds already. */
const props = defineProps({ product: { type: Object, required: true } });
const emit = defineEmits(['close', 'save']);
const before = inCart(props.product.id)?.quantity ?? 0;
const quantity = ref(before || 1);
const pieces = computed(() => Math.max(0, Math.floor(Number(quantity.value) || 0)));
const left = computed(() => props.product.stock - pieces.value);
const action = computed(() => {
    if (before && !pieces.value) return 'ដកចេញពីកន្ត្រក';
    return before ? 'រក្សាទុកចំនួន' : 'ដាក់ចូលកន្ត្រក';
});
</script>

<template>
    <Modal :title="product.name" sheet @close="emit('close')">
        <form class="space-y-4" @submit.prevent="emit('save', pieces)">
            <div class="flex items-center gap-4">
                <ProductImage :src="product.images?.[0]" :icon="product.category?.icon" class="size-24 shrink-0 rounded-lg" />
                <div class="min-w-0">
                    <p class="num text-2xl font-bold">{{ usd(product.selling_price) }}</p>
                    <p class="num text-[15px]" :class="product.stock <= product.low_stock ? 'text-warn' : 'text-soft'">{{ product.stock > 0 ? `សល់ ${product.stock}` : 'អស់ស្តុក' }}</p>
                    <PromoBadge v-if="product.promotion?.is_active" :promo="product.promotion" class="mt-1 inline-block" />
                </div>
            </div>
            <div class="grid grid-cols-[3.5rem_1fr_3.5rem] gap-2">
                <button type="button" class="btn btn-line min-h-14 px-0!" aria-label="បន្ថយ" :disabled="!pieces" @click="quantity = pieces - 1"><Icon name="minus" /></button>
                <input v-model="quantity" type="number" min="0" max="100000" step="1" inputmode="numeric" class="field num text-center text-2xl! font-bold [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none" aria-label="ចំនួន" @focus="$event.target.select()">
                <button type="button" class="btn btn-line min-h-14 px-0!" aria-label="បន្ថែម" @click="quantity = pieces + 1"><Icon name="plus" /></button>
            </div>
            <p v-if="left < 0 && product.stock > 0" class="num text-[15px] text-warn">លើសស្តុក (សល់ {{ product.stock }}) — នៅតែលក់បាន</p>
            <button class="btn min-h-14 w-full text-lg" :class="before && !pieces ? 'btn-bad' : 'btn-dark'" :disabled="!before && !pieces" autofocus>{{ action }}<span v-if="pieces && !product.promotion?.is_active" class="num font-normal opacity-80">{{ usd(product.selling_price * pieces) }}</span></button>
        </form>
    </Modal>
</template>
