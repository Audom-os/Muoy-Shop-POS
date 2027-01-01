<script setup>
import { computed, reactive } from 'vue';
import { usd } from '../format';
import { itemFacts } from '../itemFacts';
import { inCart, lineDiscount, lineOk, lineTotal, ownDiscount, priceOf } from '../posCart';
import DiscountInput from './DiscountInput.vue';
import Icon from './Icon.vue';
import Modal from './Modal.vue';
import ProductImage from './ProductImage.vue';
import PromoBadge from './PromoBadge.vue';

/** How many pieces of an item go into the cart of the POS, for each of its colours, and what comes off them. It opens with what the cart holds already. */
const props = defineProps({ product: { type: Object, required: true } });
const emit = defineEmits(['close', 'save']);
const facts = itemFacts(props.product);
const one = facts.all.length === 1;
// What can be handed over now comes first.
const rows = reactive([...facts.all].sort((a, b) => (b.stock > 0) - (a.stock > 0)).map((colour) => {
    const held = inCart(colour.id), before = held?.quantity ?? 0, off = held?.off ?? '', offUnit = held?.offUnit ?? '%';
    return { colour, before, quantity: before || (one ? 1 : 0), off, offUnit, start: { off, offUnit } };
}));
const pieces = (row) => Math.max(0, Math.floor(Number(row.quantity) || 0));
const all = computed(() => rows.reduce((n, row) => n + pieces(row), 0));
const had = rows.some((row) => row.before);
// An item on a promotion is not discounted a second time.
const promoted = Boolean(props.product.promotion?.is_active) && !ownDiscount.value;
const line = (row) => ({ id: row.colour.id, price: priceOf(row.colour), quantity: pieces(row), off: promoted ? '' : row.off, offUnit: row.offUnit });
const NONE = new Map(); // nothing is free without a promotion
const full = (row) => lineTotal(line(row), NONE);
const off = (row) => lineDiscount(line(row), NONE);
const wrong = (row) => pieces(row) > 0 && !lineOk(line(row));
const changed = computed(() => rows.some((row) => pieces(row) !== row.before || (pieces(row) && (row.off !== row.start.off || row.offUnit !== row.start.offUnit))));
const sum = computed(() => rows.reduce((total, row) => total + Math.round((full(row) - off(row)) * 100), 0) / 100);
const action = computed(() => {
    if (had && !all.value) return 'ដកចេញពីកន្ត្រក';
    return had ? 'រក្សាទុក' : 'ដាក់ចូលកន្ត្រក';
});
const left = (colour) => (colour.stock > 0 ? `សល់ ${colour.stock}` : `អស់ស្តុក${colour.stock < 0 ? ` (${colour.stock})` : ''}`);
const tone = (colour) => (colour.stock <= 0 ? 'text-bad' : colour.stock <= colour.low_stock ? 'text-warn' : 'text-soft');
// The promotion and the category are the same for every colour.
const save = () => emit('save', rows.map((row) => [{ ...row.colour, promotion: props.product.promotion, category: props.product.category }, pieces(row), promoted ? {} : { off: row.off, offUnit: row.offUnit }]));
</script>

<template>
    <Modal :title="facts.name" sheet @close="emit('close')">
        <form class="space-y-4" novalidate @submit.prevent="save">
            <PromoBadge v-if="promoted" :promo="product.promotion" class="inline-block" />
            <ul class="max-h-[55dvh] overflow-y-auto" :class="!one && '-mx-5 divide-y divide-line border-y border-line'">
                <li v-for="row in rows" :key="row.colour.id" class="flex flex-wrap items-center gap-3" :class="!one && 'px-5 py-3'">
                    <ProductImage :src="row.colour.images?.[0]" :icon="product.category?.icon" class="shrink-0 rounded-lg" :class="one ? 'size-24' : 'size-14'" />
                    <div class="min-w-0 flex-1">
                        <p v-if="!one" class="text-[15px] font-medium wrap-break-word">{{ row.colour.variant || row.colour.sku }}</p>
                        <p class="num flex flex-wrap items-baseline gap-x-2"><b :class="one && 'text-2xl'">{{ usd(priceOf(row.colour)) }}</b><span class="text-sm" :class="tone(row.colour)">{{ left(row.colour) }}</span></p>
                    </div>
                    <div class="flex items-center gap-1" :class="one && 'mt-1 w-full gap-2!'">
                        <button type="button" class="btn btn-line px-0!" :class="one ? 'min-h-14 w-14' : 'w-11'" :aria-label="`បន្ថយ ${row.colour.name}`" :disabled="!pieces(row)" @click="row.quantity = pieces(row) - 1"><Icon name="minus" /></button>
                        <input v-model="row.quantity" type="number" min="0" max="100000" step="1" inputmode="numeric" class="field num px-1! text-center font-bold [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none" :class="one ? 'min-h-14 flex-1 text-2xl!' : 'w-12! text-lg!'" :aria-label="`ចំនួន ${row.colour.name}`" @focus="$event.target.select()">
                        <button type="button" class="btn btn-line px-0!" :class="one ? 'min-h-14 w-14' : 'w-11'" :aria-label="`បន្ថែម ${row.colour.name}`" @click="row.quantity = pieces(row) + 1"><Icon name="plus" /></button>
                    </div>
                    <div v-if="!promoted && (one || pieces(row))" class="flex w-full items-center justify-between gap-3">
                        <span class="text-[15px]" :class="one ? 'font-medium' : 'text-soft'">បញ្ចុះតម្លៃ</span>
                        <span v-if="off(row)" class="num ml-auto text-[15px] text-good">-{{ usd(off(row)) }}</span>
                        <DiscountInput v-model:amount="row.off" v-model:unit="row.offUnit" :small="!one" :max="full(row)" :label="`បញ្ចុះតម្លៃ ${row.colour.name}`" />
                    </div>
                    <p v-if="wrong(row)" class="num w-full text-sm text-bad" role="alert">បញ្ចុះបានច្រើនបំផុត {{ row.offUnit === '$' ? usd(full(row)) : '100%' }}</p>
                    <p v-if="row.colour.stock > 0 && pieces(row) > row.colour.stock" class="num w-full text-sm text-warn">លើសស្តុក (សល់ {{ row.colour.stock }}) — នៅតែលក់បាន</p>
                </li>
            </ul>
            <button class="btn min-h-14 w-full text-lg" :class="had && !all ? 'btn-bad' : 'btn-dark'" :disabled="rows.some(wrong) || (!changed && !(had && one))" autofocus>{{ action }}<span v-if="all && !promoted" class="num font-normal opacity-80">{{ usd(sum) }}</span></button>
        </form>
    </Modal>
</template>
