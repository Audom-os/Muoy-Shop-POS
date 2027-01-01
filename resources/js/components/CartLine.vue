<script setup>
import { nextTick, ref } from 'vue';
import { usd } from '../format';
import { changeQuantity, lineDiscount, lineOk, lineTotal, promo } from '../posCart';
import DiscountInput from './DiscountInput.vue';
import Icon from './Icon.vue';
import ProductImage from './ProductImage.vue';
import PromoNote from './PromoNote.vue';

/** One item in the cart of the POS. */
defineProps({ item: { type: Object, required: true } }); // the cart's own, changed here
const open = ref(false); // its discount
const box = ref(null);

function toggle() {
    open.value = !open.value;
    if (open.value) nextTick(() => box.value?.focus());
}
</script>

<template>
    <li class="flex gap-3 px-4 py-3">
        <ProductImage :src="item.image" :icon="item.icon" class="size-16 shrink-0 self-start rounded-lg" />
        <div class="min-w-0 flex-1">
            <div class="flex justify-between gap-3 text-[15px]">
                <span class="min-w-0">{{ item.name }}<span class="num block text-sm text-soft">{{ usd(item.price) }}</span></span>
                <span class="num shrink-0 text-right"><b class="block">{{ usd(lineTotal(item) - lineDiscount(item)) }}</b><s v-if="lineDiscount(item)" class="text-sm text-soft">{{ usd(lineTotal(item)) }}</s></span>
            </div>
            <PromoNote :item="item" :promo="promo" />
            <div class="mt-1.5 flex items-center gap-1">
                <button type="button" class="icon-btn border border-line" :aria-label="item.quantity > 1 ? `បន្ថយ ${item.name}` : `ដក ${item.name} ចេញ`" @click="changeQuantity(item, -1)"><Icon :name="item.quantity > 1 ? 'minus' : 'trash'" class="size-4" /></button>
                <span class="num w-10 text-center text-lg font-medium">{{ item.quantity }}</span>
                <button type="button" class="icon-btn border border-line" :aria-label="`បន្ថែម ${item.name}`" @click="changeQuantity(item, 1)"><Icon name="plus" class="size-4" /></button>
                <button v-if="!item.promo" type="button" class="num ml-auto min-h-10 shrink-0 rounded-lg px-2 text-[15px] hover:bg-mist" :class="item.off > 0 ? 'font-medium text-good' : 'text-soft underline underline-offset-4'" :aria-expanded="open" :aria-label="`បញ្ចុះតម្លៃ ${item.name}`" @click="toggle">{{ item.off > 0 ? `បញ្ចុះ ${item.offUnit === '$' ? usd(item.off) : `${item.off}%`}` : 'បញ្ចុះ' }}</button>
            </div>
            <DiscountInput v-if="open && !item.promo" ref="box" v-model:amount="item.off" v-model:unit="item.offUnit" :max="lineTotal(item)" :label="`បញ្ចុះតម្លៃ ${item.name}`" class="mt-2 justify-end" @keydown.enter.prevent="open = false" />
            <p v-if="!lineOk(item)" class="num mt-1 text-sm text-bad" role="alert">បញ្ចុះបានច្រើនបំផុត {{ item.offUnit === '$' ? usd(lineTotal(item)) : '100%' }}</p>
            <p v-if="item.quantity > item.stock" class="num mt-1.5 text-sm text-warn">{{ item.stock > 0 ? `លើសស្តុក (សល់ ${item.stock})` : 'អស់ស្តុក — នៅតែលក់បាន' }}</p>
        </div>
    </li>
</template>
