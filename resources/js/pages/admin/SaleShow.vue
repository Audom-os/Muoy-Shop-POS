<script setup>
import { computed, nextTick, reactive, ref } from 'vue';
import { useRoute } from 'vue-router';
import api from '../../api';
import FormField from '../../components/FormField.vue';
import Icon from '../../components/Icon.vue';
import Modal from '../../components/Modal.vue';
import PaidIn from '../../components/PaidIn.vue';
import Receipt from '../../components/Receipt.vue';
import StatusBadge from '../../components/StatusBadge.vue';
import { CHANNELS, dateTime, invoiceMoney, khr, PAYMENTS, paymentText, riel, rielKind, startRiel, usd } from '../../format';
import { onLive } from '../../live';
import { printing, printReceipt } from '../../printer';
import { addressText, may, shop, toast, toastError } from '../../store';

const route = useRoute();
const sale = ref(null);
const error = ref('');
const dialog = ref(null); // 'pay' | 'method' | 'cancel'
const method = ref('cash');
const inRiel = reactive(startRiel());
const kind = computed(() => rielKind(method.value));
const money = computed(() => invoiceMoney(sale.value));
// A delivery fee written in the note is in dollars.
const note = computed(() => (sale.value.in_riel ? sale.value.note?.replace(/\$(\d+(?:\.\d+)?)/g, (_, amount) => money.value.text(amount)) : sale.value.note));
// Written a while after it was sold: its receipt may carry the number from before.
const earlier = computed(() => sale.value.offline_no && new Date(sale.value.created_at) - new Date(sale.value.sold_at) > 3000);
const changed = computed(() => method.value !== sale.value.payment_method || inRiel[kind.value] !== sale.value.in_riel);
const busy = ref(false);

api.get(`admin/sales/${route.params.id}`).then((s) => { sale.value = s; if (PAYMENTS[s.payment_method]) method.value = s.payment_method; }).catch((e) => { error.value = e.message; });
// Somebody else, or the Telegram bot, may settle it meanwhile. An open window is left alone.
onLive('admin', async () => {
    const now = sale.value && await api.get(`admin/sales/${sale.value.id}`).catch(() => null);
    if (now && !dialog.value && !busy.value) sale.value = now;
});

function editMethod() {
    method.value = PAYMENTS[sale.value.payment_method] ? sale.value.payment_method : '';
    Object.assign(inRiel, startRiel(), { [rielKind(sale.value.payment_method)]: sale.value.in_riel });
    dialog.value = 'method';
}

async function act(action, data, done, send = api.post) {
    busy.value = true;
    try {
        sale.value = await send(`admin/sales/${sale.value.id}/${action}`, data);
        dialog.value = null;
        toast(done);
    } catch (e) {
        toastError(e);
    } finally {
        busy.value = false;
    }
}
const small = ref(false); // print the narrow till receipt instead of the full invoice
async function print(narrow) {
    small.value = narrow;
    await nextTick();
    if (narrow) await printReceipt();
    else window.print();
}
</script>

<template>
    <p v-if="error" class="py-20 text-center text-bad">{{ error }}</p>
    <p v-else-if="!sale" class="py-20 text-center text-soft">កំពុងផ្ទុក…</p>
    <div v-else class="mx-auto max-w-2xl">
        <div class="no-print mb-4 grid grid-cols-2 gap-2 *:px-3! sm:flex sm:flex-wrap">
            <RouterLink :to="{ name: 'sales' }" class="btn btn-line"><Icon name="back" />ការលក់</RouterLink>
            <button type="button" class="btn btn-line" @click="print(false)"><Icon name="print" />បោះពុម្ព A4</button>
            <button type="button" class="btn btn-line" :disabled="printing" @click="print(true)"><Icon name="print" />បង្កាន់ដៃតូច</button>
            <button v-if="sale.status === 'unpaid'" type="button" class="btn btn-dark" @click="dialog = 'pay'">ទទួលប្រាក់</button>
            <button v-if="may('payment_edit') && sale.status === 'paid'" type="button" class="btn btn-line" @click="editMethod"><Icon name="edit" />កែវិធីបង់ប្រាក់</button>
            <button v-if="may('sales_cancel') && sale.status !== 'cancelled'" type="button" class="btn btn-bad sm:ml-auto" @click="dialog = 'cancel'">បោះបង់ការលក់</button>
        </div>

        <Receipt v-if="small" :sale="sale" class="hidden print:block" />
        <article class="panel p-6 sm:p-8 print:border-0 print:p-0" :class="small && 'print:hidden'">
            <header class="flex items-start justify-between gap-4 border-b border-ink pb-5">
                <div>
                    <img src="/images/logo-full.png" :alt="shop.settings.shop_name" class="w-32">
                    <p class="num mt-2 text-sm">{{ shop.settings.phone }}</p>
                    <p class="text-sm">{{ addressText }}</p>
                </div>
                <div class="text-right">
                    <h2 class="text-xl">វិក្កយបត្រ</h2>
                    <p class="num font-medium">{{ sale.invoice_no }}</p>
                    <p v-if="earlier" class="num text-sm text-soft">លេខលើបង្កាន់ដៃ {{ sale.offline_no }}</p>
                    <p class="num text-sm text-soft">{{ dateTime(sale.sold_at) }}</p>
                    <StatusBadge :status="sale.status" class="mt-2" />
                </div>
            </header>

            <dl class="grid grid-cols-2 gap-4 py-5 text-[15px]">
                <div><dt class="text-sm text-soft">អតិថិជន</dt><dd>{{ sale.customer?.name ?? 'អតិថិជនទូទៅ' }}</dd><dd class="num">{{ sale.customer?.phone }}</dd></div>
                <div class="text-right"><dt class="text-sm text-soft">បង់ប្រាក់</dt><dd>{{ paymentText(sale) }}</dd><dd class="no-print text-soft">លក់តាម {{ CHANNELS[sale.channel] }}</dd></div>
            </dl>

            <div class="table-wrap -mx-4 max-sm:-mx-2">
                <table class="table max-sm:[&_td]:px-2 max-sm:[&_th]:px-2">
                    <thead><tr><th>ទំនិញ</th><th class="r">ចំនួន</th><th class="r">តម្លៃ</th><th class="r">សរុប</th></tr></thead>
                    <tbody>
                        <template v-for="i in sale.items" :key="i.id">
                            <tr :class="i.discount > 0 && '*:border-b-0! *:pb-0!'"><td>{{ i.product_name }}</td><td class="r">{{ i.quantity }}<span v-if="i.free_quantity" class="block text-sm text-soft">ថែម {{ i.free_quantity }}</span></td><td class="r">{{ money.text(i.unit_price) }}</td><td class="r">{{ money.text(i.line_total) }}</td></tr>
                            <tr v-if="i.discount > 0" class="text-soft *:pt-0!"><td colspan="3">បញ្ចុះតម្លៃ</td><td class="r">-{{ money.text(i.discount) }}</td></tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <dl class="num ml-auto max-w-72 space-y-1 border-t border-ink pt-4">
                <template v-if="sale.discount > 0">
                    <div class="flex justify-between"><dt>តម្លៃទំនិញ</dt><dd>{{ money.text(sale.subtotal) }}</dd></div>
                    <div v-if="money.onItems" class="flex justify-between"><dt>បញ្ចុះលើទំនិញ</dt><dd>-{{ money.text(money.onItems) }}</dd></div>
                    <div v-if="money.onAll > 0" class="flex justify-between"><dt>{{ money.onItems ? 'បញ្ចុះសរុប' : 'បញ្ចុះតម្លៃ' }}</dt><dd>-{{ money.text(money.onAll) }}</dd></div>
                </template>
                <div v-if="money.rounding" class="flex justify-between"><dt>បង្គត់</dt><dd>{{ riel(money.rounding) }}</dd></div>
                <div class="flex items-baseline justify-between text-xl font-bold"><dt>សរុប</dt><dd>{{ money.total }}</dd></div>
                <div v-if="money.other" class="text-right text-soft">{{ money.other }}</div>
            </dl>
            <p v-if="sale.note" class="mt-4 text-[15px]"><span class="text-soft">កំណត់ចំណាំ៖</span> {{ note }}</p>
            <p class="mt-8 text-center text-[15px]">សូមអរគុណ!</p>
        </article>
        <p v-if="sale.user" class="no-print mt-3 text-center text-[15px] text-soft">អ្នកលក់៖ {{ sale.user.name }}</p>
        <p v-if="sale.bank_payment" class="no-print num mt-3 text-center text-[15px] text-soft">ប្រាក់ចូល ABA {{ sale.bank_payment.money }} · {{ sale.bank_payment.payer }}<br>Trx. ID {{ sale.bank_payment.trx_id }} · APV {{ sale.bank_payment.apv }}</p>
        <p v-if="may('cost')" class="no-print num mt-3 text-center text-[15px] text-soft">ចំណេញ {{ usd(sale.total - sale.cost_total) }} (មិនបង្ហាញលើក្រដាសបោះពុម្ពទេ)</p>

        <Modal v-if="dialog === 'pay'" title="ទទួលប្រាក់" @close="dialog = null">
            <form class="space-y-4" @submit.prevent="act('pay', { payment_method: method, in_riel: inRiel[kind] }, 'បានកត់ត្រាថាបង់រួច')">
                <p>ទឹកប្រាក់ត្រូវទទួល <b class="num">{{ inRiel[kind] ? khr(sale.total) : usd(sale.total) }}</b></p>
                <FormField v-slot="{ id }" label="វិធីបង់ប្រាក់"><select :id="id" v-model="method" class="field"><option v-for="(t, k) in PAYMENTS" :key="k" :value="k">{{ t }}</option></select></FormField>
                <PaidIn v-model="inRiel[kind]" />
                <button class="btn btn-dark w-full" :disabled="busy">បានទទួលប្រាក់</button>
            </form>
        </Modal>
        <Modal v-if="dialog === 'method'" title="កែវិធីបង់ប្រាក់" @close="dialog = null">
            <form class="space-y-4" @submit.prevent="act('payment-method', { payment_method: method, in_riel: inRiel[kind] }, 'បានកែវិធីបង់ប្រាក់', api.put)">
                <p class="num">{{ sale.invoice_no }} · <b>{{ money.total }}</b><span class="block text-[15px] text-soft">ឥឡូវ៖ {{ paymentText(sale) }} · {{ sale.in_riel ? 'រៀល' : 'ដុល្លារ' }}</span></p>
                <div class="grid grid-cols-3 gap-2">
                    <label v-for="(text, key) in PAYMENTS" :key="key" class="flex min-h-12 cursor-pointer items-center justify-center rounded-lg border px-2 text-[15px] font-medium has-focus-visible:outline-2" :class="method === key ? 'border-ink bg-ink text-white' : 'border-line'">
                        <input v-model="method" type="radio" name="method" :value="key" class="sr-only">{{ text }}
                    </label>
                </div>
                <PaidIn v-if="method" v-model="inRiel[kind]" />
                <p class="text-[15px] text-soft">វិក្កយបត្រ និងរបាយការណ៍នឹងប្ដូរតាម។ តម្លៃ និងស្តុកមិនប្រែប្រួលទេ។<template v-if="sale.received_usd !== null && changed"> ប្រាក់ទទួល និងប្រាក់អាប់លើបង្កាន់ដៃនឹងត្រូវដកចេញ។</template></p>
                <button class="btn btn-dark w-full" :disabled="busy || !method || !changed">រក្សាទុក</button>
            </form>
        </Modal>
        <Modal v-if="dialog === 'cancel'" title="បោះបង់ការលក់នេះ?" @close="dialog = null">
            <p>ទំនិញនឹងត្រូវបញ្ចូលទៅស្តុកវិញ ហើយទឹកប្រាក់នេះនឹងមិនរាប់ក្នុងរបាយការណ៍ទេ។ មិនអាចត្រឡប់វិញបានឡើយ។</p>
            <div class="mt-5 flex justify-end gap-2">
                <button type="button" class="btn btn-line" @click="dialog = null">មិនបោះបង់</button>
                <button type="button" class="btn btn-bad" :disabled="busy" @click="act('cancel', null, 'បានបោះបង់ការលក់')">បោះបង់ការលក់</button>
            </div>
        </Modal>
    </div>
</template>
