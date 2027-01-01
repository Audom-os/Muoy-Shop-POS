<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { net } from '../api';
import { changeFor, dateTime, invoiceMoney, khr, paymentText, riel, toRiel, usd } from '../format';
import { choosing, noPrinter, printer, printing, printReceipt } from '../printer';
import AutoPrint from './AutoPrint.vue';
import Icon from './Icon.vue';
import PrinterDialog from './PrinterDialog.vue';
import Receipt from './Receipt.vue';

/** Shown by the POS after a sale: the change to hand back, a summary, and the receipt. */
const props = defineProps({ sale: { type: Object, required: true } });
const emit = defineEmits(['next']);

const nextButton = ref(null);
// Enter starts the next sale. Wait for the payment window to go away first, it holds the focus.
onMounted(() => nextTick(() => {
    nextButton.value?.focus();
    if (printer.auto && props.sale.status === 'paid' && !noPrinter()) print();
}));

// The invoice number comes a moment after the sale. A receipt waits for it, but not for long.
const WAIT = 3000;
const numbering = ref(false);
const receipt = ref(null);
const leaving = ref(false);
async function print() {
    numbering.value = true;
    const until = new Date(props.sale.sold_at).getTime() + WAIT;
    while (props.sale.unsent && net.online && !leaving.value && Date.now() < until) await new Promise((resolve) => setTimeout(resolve, 100));
    await Promise.all([...receipt.value?.querySelectorAll('img') ?? []].map((img) => img.decode().catch(() => {})));
    await printReceipt();
    numbering.value = false;
}
/** The receipt is printed from this page, so the next sale waits until it is out. */
function next() {
    if (numbering.value || printing.value) leaving.value = true;
    else emit('next');
}
watch([numbering, printing], () => { if (leaving.value && !numbering.value && !printing.value) emit('next'); });

const paid = computed(() => props.sale.status === 'paid');
const change = computed(() => changeFor(props.sale.total, props.sale.received_usd, props.sale.received_khr, props.sale.exchange_rate ?? undefined));
const owesChange = computed(() => props.sale.received_usd != null && change.value.usd > 0);
const money = computed(() => invoiceMoney(props.sale));
// The large amount, and the same in the other currency for who did not pay in riel.
const large = computed(() => {
    if (!owesChange.value) return [money.value.total, money.value.other];
    if (props.sale.in_riel) return [riel(Math.max(0, props.sale.received_khr - toRiel(props.sale.total, props.sale.exchange_rate))), ''];
    const { usd: due, dollars, riel: rest } = change.value;
    return [usd(due), khr(due, props.sale.exchange_rate ?? undefined) + (dollars && rest ? ` ឬ $${dollars} + ${riel(rest)}` : '')];
});
const received = computed(() => [props.sale.received_usd > 0 && usd(props.sale.received_usd), props.sale.received_khr > 0 && riel(props.sale.received_khr)].filter(Boolean).join(' + '));
const facts = computed(() => [
    owesChange.value && ['សរុប', money.value.total],
    owesChange.value && ['ប្រាក់ទទួល', received.value],
    ['បង់តាម', paymentText(props.sale)],
    props.sale.bank_payment && ['ប្រាក់ចូល ABA', `${props.sale.bank_payment.money} · ${props.sale.bank_payment.payer}`],
    ['អតិថិជន', props.sale.customer?.name ?? 'អតិថិជនទូទៅ'],
    ['ចំនួនទំនិញ', props.sale.items.reduce((n, i) => n + i.quantity, 0)],
].filter(Boolean));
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
                            <p v-if="sale.unsent && !net.online" class="text-[15px] text-warn">អត់ Internet៖ វានឹងផ្ញើខ្លួនឯង ហើយទទួលលេខ INV ពេលមានវិញ</p>
                        </div>
                    </div>

                    <div class="num mt-6 rounded-xl px-5 py-4" :class="owesChange ? 'bg-good-bg text-good' : paid ? 'bg-mist' : 'bg-warn-bg text-warn'">
                        <p class="font-medium">{{ owesChange ? 'ប្រាក់ត្រូវអាប់' : paid ? 'សរុប' : 'នៅជំពាក់' }}</p>
                        <p class="text-5xl leading-tight font-bold sm:text-6xl">{{ large[0] }}</p>
                        <p v-if="large[1]" class="mt-1 text-lg">{{ large[1] }}</p>
                    </div>

                    <dl class="num mt-4 divide-y divide-line">
                        <div v-for="[label, value] in facts" :key="label" class="flex justify-between gap-4 py-2.5"><dt class="shrink-0 text-soft">{{ label }}</dt><dd class="text-right font-medium wrap-anywhere">{{ value }}</dd></div>
                    </dl>

                    <div class="mt-auto grid gap-3 pt-6 sm:grid-cols-2">
                        <button ref="nextButton" type="button" class="btn btn-dark min-h-14 text-lg" :disabled="leaving" @click="next"><Icon name="plus" />{{ leaving ? 'កំពុងបោះពុម្ព…' : 'ការលក់ថ្មី' }}</button>
                        <div class="flex gap-2">
                            <button type="button" class="btn btn-line min-h-14 flex-1 px-3 text-base" :disabled="printing || numbering" @click="print"><Icon name="print" />{{ printing || numbering ? 'កំពុងបោះពុម្ព…' : 'បោះពុម្ពបង្កាន់ដៃ' }}</button>
                            <button type="button" class="btn btn-line num min-h-14 px-3 text-sm" aria-label="ទំហំក្រដាស និងម៉ាស៊ីនបោះពុម្ព" @click="choosing = true"><Icon name="gear" />{{ printer.paper }}</button>
                        </div>
                        <AutoPrint class="sm:col-span-2" />
                        <p v-if="printer.auto && noPrinter()" class="text-[15px] text-warn sm:col-span-2">មិនទាន់ជ្រើសម៉ាស៊ីនបោះពុម្ព។ <button type="button" class="font-bold underline underline-offset-4" @click="choosing = true">ជ្រើសឥឡូវ</button></p>
                    </div>
                </section>
                <section class="flex items-start justify-center border-line bg-neutral-200/60 p-5 max-md:border-t md:border-l md:py-8 print:block print:border-0 print:bg-white print:p-0" aria-label="បង្កាន់ដៃ">
                    <div ref="receipt" class="max-h-[75dvh] max-w-full overflow-y-auto bg-white p-4 shadow-md print:max-h-none print:overflow-visible print:p-0 print:shadow-none"><Receipt :sale="sale" /></div>
                </section>
            </div>
        </main>
        <PrinterDialog v-if="choosing" />
    </div>
</template>
