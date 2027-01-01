<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { net } from '../api';
import { dateTime, usd } from '../format';
import { giveUp, late, sendSales, startSending, unsent } from '../unsent';
import Icon from './Icon.vue';
import Modal from './Modal.vue';

/** Says that there is no Internet, and which sales are still only on this device. */
onMounted(startSending);
const route = useRoute();
const open = ref(false);
const asking = ref(null); // the sale whose bin was tapped once
const refused = computed(() => unsent.value.filter((row) => row.error).length);
const waiting = computed(() => unsent.value.length);
const text = computed(() => {
    if (refused.value) return `${refused.value} វិក្កយបត្រផ្ញើមិនបាន`;
    if (net.online) return `កំពុងផ្ញើ ${waiting.value} វិក្កយបត្រ…`;
    if (waiting.value) return `អត់ Internet · ${waiting.value} វិក្កយបត្ររង់ចាំផ្ញើ`;
    return route.name === 'pos' ? 'អត់ Internet។ នៅតែលក់ និងគិតលុយបាន' : 'អត់ Internet។ នេះជាទិន្នន័យចុងក្រោយ';
});

async function remove(row) {
    if (asking.value === row.key) await giveUp(row);
    else asking.value = row.key;
}
</script>

<template>
    <div v-if="!net.online || late.length" class="no-print num flex min-h-10 shrink-0 items-center justify-center gap-3 px-4 py-1 text-[15px]" :class="refused ? 'bg-bad-bg text-bad' : 'bg-warn-bg text-warn'" role="status">
        <span>{{ text }}</span>
        <button v-if="waiting" type="button" class="min-h-9 font-bold underline underline-offset-4" @click="open = true">មើល</button>
    </div>
    <Modal v-if="open" title="វិក្កយបត្រមិនទាន់ផ្ញើ" sheet @close="open = false">
        <p v-if="!waiting" class="py-6 text-center">ផ្ញើអស់ហើយ</p>
        <template v-else>
            <p class="text-[15px] text-soft">វាស្ថិតក្នុងម៉ាស៊ីននេះ ហើយផ្ញើខ្លួនឯងពេលមាន Internet វិញ។ សូមកុំលុប App ឬសម្អាតទិន្នន័យ browser មុនផ្ញើអស់។</p>
            <ul class="-mx-5 mt-4 max-h-[50dvh] divide-y divide-line overflow-y-auto border-y border-line">
                <li v-for="row in unsent" :key="row.key" class="flex items-center gap-3 px-5 py-3">
                    <div class="min-w-0 flex-1">
                        <p class="num flex justify-between gap-3"><span class="font-medium">{{ row.no }}</span><b>{{ usd(row.sale.total) }}</b></p>
                        <p class="num truncate text-sm text-soft">{{ dateTime(row.at) }} · {{ row.sale.items.map((i) => i.product_name).join(', ') }}</p>
                        <p v-if="row.error" class="text-sm text-bad">{{ row.error }}</p>
                    </div>
                    <button v-if="row.error" type="button" class="shrink-0" :class="asking === row.key ? 'btn btn-bad px-3' : 'icon-btn'" :aria-label="asking === row.key ? 'បញ្ជាក់ថាលុបវិក្កយបត្រនេះ' : 'លុបវិក្កយបត្រនេះ'" @click="remove(row)" @blur="asking = null"><Icon name="trash" /><span v-if="asking === row.key">លុប?</span></button>
                </li>
            </ul>
            <button type="button" class="btn btn-dark mt-4 min-h-12 w-full" @click="sendSales(true)"><Icon name="send" />ផ្ញើឥឡូវ</button>
        </template>
    </Modal>
</template>
