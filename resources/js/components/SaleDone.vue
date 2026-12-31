<script setup>
import { computed, nextTick, onMounted, ref } from 'vue';
import { changeFor, dateTime, khr, paymentText, riel, usd } from '../format';
import Icon from './Icon.vue';
import Receipt from './Receipt.vue';

/** Shown by the POS after a sale: the change to hand back, a summary, and the receipt. */
const props = defineProps({ sale: { type: Object, required: true } });
defineEmits(['next']);

const nextButton = ref(null);
// Enter starts the next sale. Wait for the payment window to go away first, it holds the focus.
onMounted(() => nextTick(() => nextButton.value?.focus()));

const paid = computed(() => props.sale.status === 'paid');
const change = computed(() => changeFor(props.sale.total, props.sale.received_usd, props.sale.received_khr, props.sale.exchange_rate ?? undefined));
const owesChange = computed(() => props.sale.received_usd != null && change.value.usd > 0);
const received = computed(() => [props.sale.received_usd > 0 && usd(props.sale.received_usd), props.sale.received_khr > 0 && riel(props.sale.received_khr)].filter(Boolean).join(' + '));
const facts = computed(() => [
    owesChange.value && ['សរុប', usd(props.sale.total)],
    owesChange.value && ['ប្រាក់ទទួល', received.value],
    ['បង់តាម', paymentText(props.sale)],
    ['អតិថិជន', props.sale.customer?.name ?? 'អតិថិជនទូទៅ'],
    ['ចំនួនទំនិញ', props.sale.items.reduce((n, i) => n + i.quantity, 0)],
].filter(Boolean));
const print = () => window.print();
</script>

<template>
    <div class="flex min-h-dvh flex-col bg-mist print:block print:min-h-0 print:bg-white">
        <header class="no-print flex h-16 shrink-0 items-center gap-3 bg-ink px-4 text-white">
            <img src="/images/logo-mark.png" alt="Muoy Shop" class="h-8 w-auto invert">
            <h1 class="text-lg">POS</h1>
        </header>
        <main class="flex flex-1 items-center justify-center p-3 sm:p-6 print:block print:p-0">
            <div class="grid w-full max-w-4xl overflow-hidden rounded-2xl border border-line bg-white md:grid-cols-[1fr_22rem] print:block print:rounded-none print:border-0">
                <section class="no-print flex flex-col p-5 sm:p-8">
                    <div class="flex items-center gap-4">
                        <span class="flex size-14 shrink-0 items-center justify-center rounded-full" :class="paid ? 'bg-good-bg text-good' : 'bg-warn-bg text-warn'"><Icon name="check" class="size-8!" /></span>
                        <div>
                            <h2 class="text-2xl">{{ paid ? 'លក់រួចរាល់' : 'បានកត់ជំពាក់' }}</h2>
                            <p class="num text-[15px] text-soft">{{ sale.invoice_no }} · {{ dateTime(sale.sold_at) }}</p>
                        </div>
                    </div>

                    <div class="num mt-6 rounded-xl px-5 py-4" :class="owesChange ? 'bg-good-bg text-good' : paid ? 'bg-mist' : 'bg-warn-bg text-warn'">
                        <p class="font-medium">{{ owesChange ? 'ប្រាក់ត្រូវអាប់' : paid ? 'សរុប' : 'នៅជំពាក់' }}</p>
                        <p class="text-5xl leading-tight font-bold sm:text-6xl">{{ usd(owesChange ? change.usd : sale.total) }}</p>
                        <p class="mt-1 text-lg">{{ khr(owesChange ? change.usd : sale.total, sale.exchange_rate ?? undefined) }}<template v-if="owesChange && change.dollars && change.riel"> ឬ ${{ change.dollars }} + {{ riel(change.riel) }}</template></p>
                    </div>

                    <dl class="num mt-4 divide-y divide-line">
                        <div v-for="[label, value] in facts" :key="label" class="flex justify-between gap-4 py-2.5"><dt class="shrink-0 text-soft">{{ label }}</dt><dd class="text-right font-medium wrap-anywhere">{{ value }}</dd></div>
                    </dl>

                    <div class="mt-auto grid gap-3 pt-6 sm:grid-cols-2">
                        <button ref="nextButton" type="button" class="btn btn-dark min-h-14 text-lg" @click="$emit('next')"><Icon name="plus" />ការលក់ថ្មី</button>
                        <button type="button" class="btn btn-line min-h-14 text-base" @click="print"><Icon name="print" />បោះពុម្ពបង្កាន់ដៃ</button>
                    </div>
                </section>
                <section class="flex items-start justify-center border-line bg-neutral-200/60 p-5 max-md:border-t md:border-l md:py-8 print:block print:border-0 print:bg-white print:p-0" aria-label="បង្កាន់ដៃ">
                    <div class="max-h-[75dvh] max-w-full overflow-y-auto bg-white p-4 shadow-md print:max-h-none print:overflow-visible print:p-0 print:shadow-none"><Receipt :sale="sale" /></div>
                </section>
            </div>
        </main>
    </div>
</template>
