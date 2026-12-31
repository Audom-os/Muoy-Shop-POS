<script setup>
import { computed, onBeforeUnmount, ref } from 'vue';
import { khr, usd } from '../format';
import { toast } from '../store';
import Icon from './Icon.vue';
import KhqrCode from './KhqrCode.vue';

/** The KHQR code of an order just placed on the website. The page around it hears from the shop when the money is there. */
const props = defineProps({ order: { type: Object, required: true } });
/** Whether there is still a code to pay. */
const open = defineModel('open', { type: Boolean, required: true });

const MINUTES = 15; // same as Order::PAY_MINUTES
const inRiel = ref(true);
const round = ref(0);
const now = ref(Date.now());
let ends = 0;
let timer;
const left = computed(() => Math.max(0, Math.ceil((ends - now.value) / 1000)));
const clock = computed(() => `${Math.floor(left.value / 60)}:${String(left.value % 60).padStart(2, '0')}`);

function start() {
    clearInterval(timer);
    ends = Date.now() + MINUTES * 60000;
    now.value = Date.now();
    round.value += 1;
    open.value = true;
    timer = setInterval(() => {
        now.value = Date.now();
        if (now.value < ends) return;
        clearInterval(timer);
        open.value = false;
    }, 1000);
}
start();
onBeforeUnmount(() => clearInterval(timer));

// On an iPhone only its own share window puts a picture among the photos, where bank apps look.
const isApple = /iP(hone|ad|od)/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
const saving = ref(false);
async function save(src) {
    saving.value = true;
    try {
        const answer = await fetch(src);
        if (!answer.ok) throw new Error();
        const file = new File([await answer.blob()], `${props.order.order_no}.png`, { type: 'image/png' });
        if (isApple && navigator.canShare?.({ files: [file] })) {
            await navigator.share({ files: [file] });
        } else {
            const link = Object.assign(document.createElement('a'), { href: URL.createObjectURL(file), download: file.name });
            link.click();
            setTimeout(() => URL.revokeObjectURL(link.href), 60000);
            toast('បានរក្សាទុករូប QR');
        }
    } catch (e) {
        if (e.name !== 'AbortError') toast('រក្សាទុកមិនបាន។ សូមថតអេក្រង់ (screenshot) ជំនួសវិញ។', true);
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <section class="panel p-5 sm:p-6">
        <p class="num mb-4 flex items-baseline justify-between"><span>ត្រូវបង់</span><span class="text-right"><b class="block text-3xl leading-tight">{{ usd(order.total) }}</b><span class="text-soft">{{ khr(order.total) }}</span></span></p>
        <p v-if="order.delivery_fee === null" class="mb-4 text-[15px] text-soft">ថ្លៃដឹកមិនទាន់រាប់បញ្ចូលទេ។ ហាងនឹងប្រាប់អ្នក។</p>
        <template v-if="open">
            <KhqrCode :key="round" v-slot="{ src }" v-model:riel="inRiel" :url="`/api/shop/orders/${order.request_key}/khqr?`" bank="aba" :total="order.total" trouble="បង្ហាញ QR មិនបាន។ សូមបើកទំព័រនេះម្ដងទៀត ឬផ្ញើសារតាម Telegram។">
                <button type="button" class="btn btn-dark mx-auto mt-4 flex min-h-12 w-full max-w-80" :disabled="saving" @click="save(src)"><Icon name="download" />{{ saving ? 'កំពុងរក្សាទុក…' : 'រក្សាទុករូប QR' }}</button>
            </KhqrCode>
            <p class="mt-3 text-center text-[15px] text-soft">ស្កេនដោយ app ធនាគារណាក៏បាន។ បើប្រើទូរស័ព្ទតែមួយ សូមរក្សាទុករូប QR រួចបើកវាក្នុង app ធនាគារ។</p>
            <p class="mt-4 flex items-center gap-3 rounded-lg bg-mist px-4 py-3" role="status"><span class="size-3 shrink-0 animate-pulse rounded-full bg-good"></span><span class="flex-1 font-medium">កំពុងរង់ចាំការបង់ប្រាក់…</span><span class="num text-soft" aria-hidden="true">{{ clock }}</span></p>
        </template>
        <div v-else class="text-center">
            <p>QR នេះផុតកំណត់ហើយ។ បើអ្នកបានបង់រួច មិនបាច់បង់ម្ដងទៀតទេ។ ហាងនឹងពិនិត្យជូនអ្នក។</p>
            <button type="button" class="btn btn-dark mt-4 min-h-12" @click="start">មិនទាន់បង់ — បង្ហាញ QR ថ្មី</button>
        </div>
    </section>
</template>
