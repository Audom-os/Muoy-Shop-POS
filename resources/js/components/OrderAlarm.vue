<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { alarm, answerAlarm, startAlarm, tryAlarm } from '../alarm';
import { usd } from '../format';
import { checkOrders } from '../newOrders';
import { appVersion, asks, ringsItself, tell } from '../phoneApp';
import { allow as allowPush, later, push } from '../push';
import Icon from './Icon.vue';
import Modal from './Modal.vue';
import SwitchMark from './SwitchMark.vue';

/** The window of an order that just came in, and the settings of its sound. */
const router = useRouter();
const open = (no) => router.push(no ? { name: 'order', params: { id: no } } : { name: 'orders', query: { status: 'new' } });
function see() {
    const no = alarm.orders.length === 1 && alarm.orders[0].id !== 'test' ? alarm.orders[0].order_no : '';
    answerAlarm();
    open(no);
}

// What Android has to allow before a locked phone can ring
const allowed = ref({});
const look = async () => { allowed.value = await asks('alarm') ?? {}; };
const STEPS = {
    notifications: ['បង្ហាញការជូនដំណឹង', 'បើគ្មាន ទូរស័ព្ទមិនអាចបង្ហាញ Order ថ្មីបានទេ។'],
    battery: ['ដំណើរការពេលទូរស័ព្ទចាក់សោ', 'បើគ្មាន Android បិទ App ក្រោយមួយរយៈ។'],
    screen: ['បង្ហាញ Order លើអេក្រង់ចាក់សោ', 'អេក្រង់ភ្លឺឡើងពេលមាន Order។'],
};
const allow = (what) => tell('alarmAllow', { what_for: what });
const tried = ref(false);
const tryIt = () => { tried.value = true; tryAlarm(); };
// Android asks in a window of its own, and the page is not told when that closes.
const looking = ringsItself && setInterval(() => { if (alarm.settings && !document.hidden) look(); }, 1500);
onBeforeUnmount(() => clearInterval(looking));

const SHOWN = 'muoy-alarm-shown';
onMounted(async () => {
    startAlarm();
    if (!ringsItself) return;
    window.muoyOpen = open; // from a notification of the app
    await look();
    window.muoyRinging(await asks('ringing'));
    // Once for each version of the app: an update can take a permission away.
    if (!alarm.sound || localStorage.getItem(SHOWN) === appVersion || !Object.values(allowed.value).includes(false)) return;
    localStorage.setItem(SHOWN, appVersion);
    alarm.settings = true;
});
</script>

<template>
    <p v-if="alarm.sound && alarm.blocked && !ringsItself" class="no-print flex items-center justify-center gap-2 bg-mist px-4 py-2 text-[15px]"><Icon name="bell" />ចុចកន្លែងណាក៏បានលើទំព័រនេះម្ដង ដើម្បីឲ្យមានសំឡេងពេលមាន Order</p>
    <div v-else-if="alarm.sound && push.ask" class="no-print flex flex-wrap items-center justify-center gap-x-4 gap-y-2 bg-mist px-4 py-2 text-[15px]">
        <span class="flex items-center gap-2"><Icon name="bell" />អនុញ្ញាតការជូនដំណឹង ដើម្បីឲ្យ Browser នេះរោទ៍គ្រប់ពេលមាន Order</span>
        <span class="flex gap-2"><button type="button" class="btn btn-dark px-4" @click="allowPush(checkOrders)">អនុញ្ញាត</button><button type="button" class="btn btn-line px-4" @click="later">ពេលក្រោយ</button></span>
    </div>

    <Modal v-if="alarm.orders.length" title="មាន Order ថ្មី" sheet @close="answerAlarm">
        <ul class="divide-y divide-line">
            <li v-for="o in alarm.orders" :key="o.id" class="flex items-start justify-between gap-3 py-3 first:pt-0">
                <span class="min-w-0"><b class="block text-lg leading-normal wrap-break-word">{{ o.name }}</b><span class="num text-soft">{{ o.order_no }}</span></span>
                <b class="num text-xl">{{ usd(o.total) }}</b>
            </li>
        </ul>
        <div class="mt-4 grid grid-cols-2 gap-2"><button type="button" class="btn btn-line min-h-13 px-3" @click="answerAlarm">បិទសំឡេង</button><button type="button" class="btn btn-dark min-h-13 px-3" @click="see">មើល Order</button></div>
    </Modal>

    <Modal v-if="alarm.settings" title="សំឡេងពេលមាន Order" sheet @close="alarm.settings = false">
        <div class="space-y-3">
            <button type="button" role="switch" :aria-checked="alarm.sound" class="flex min-h-12 w-full items-center gap-3 rounded-lg border border-line px-4 text-left font-medium hover:border-ink" @click="alarm.sound = !alarm.sound"><Icon name="bell" /><span class="flex-1">រោទ៍ពេលមាន Order ពី Website</span><SwitchMark :on="alarm.sound" /></button>
            <p class="text-[15px] text-soft">{{ ringsItself ? 'រោទ៍ និងញ័រ 10 វិនាទី ទោះទូរស័ព្ទចាក់សោ បិទសំឡេង ឬបិទ App ក៏ដោយ។' : 'រោទ៍ 10 វិនាទី ពេលទំព័រ Admin ឬ POS បើកនៅលើម៉ាស៊ីននេះ។' }} វាឈប់គ្រប់ឧបករណ៍ ពេលម្នាក់បានមើល Order។</p>
            <div v-if="!ringsItself && alarm.sound && !push.works" class="flex items-center gap-3 rounded-lg bg-warn-bg px-4 py-2 text-[15px]">
                <span class="flex-1">{{ push.refused ? 'Browser នេះបានបិទការជូនដំណឹង។ សូមបើកវាវិញក្នុងការកំណត់របស់ Browser។ ' : '' }}ពេលនេះវារោទ៍តែក្នុងរយៈពេល 30 នាទី ក្រោយប្រើចុងក្រោយ។</span>
                <button v-if="!push.refused" type="button" class="btn btn-dark px-4" @click="allowPush(checkOrders)">អនុញ្ញាត</button>
            </div>
            <template v-if="ringsItself && alarm.sound">
                <template v-for="([title, why], key) in STEPS" :key="key">
                    <div v-if="key in allowed" class="flex items-center gap-3 rounded-lg px-4 py-2" :class="allowed[key] ? 'border border-line' : 'bg-warn-bg'">
                        <span class="flex-1"><span class="font-medium">{{ title }}</span><span v-if="!allowed[key]" class="block text-sm">{{ why }}</span></span>
                        <Icon v-if="allowed[key]" name="check" class="text-good" /><button v-else type="button" class="btn btn-dark px-4" @click="allow(key)">អនុញ្ញាត</button>
                    </div>
                </template>
            </template>
            <p v-if="tried && ringsItself" class="font-medium">វារោទ៍ក្នុង 5 វិនាទី។ ចាក់សោទូរស័ព្ទឥឡូវ ដើម្បីសាក។</p>
            <div class="grid grid-cols-2 gap-2 pt-1"><button type="button" class="btn btn-line" @click="tryIt">សាកសំឡេង</button><button type="button" class="btn btn-dark" @click="alarm.settings = false">រួចរាល់</button></div>
        </div>
    </Modal>
</template>
