<script setup>
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import api, { net } from '../api';
import { changeFor, dateTime, KHQR_SETTINGS, khr, PAYMENTS, rate, riel, startRiel, usd } from '../format';
import { cart, customerDiscount, discount, discountOk, extraDiscount, lineDiscount, linesDiscount, lineTotal, promo, total } from '../posCart';
import { shop } from '../store';
import { sell, sellNow } from '../unsent';
import AutoPrint from './AutoPrint.vue';
import CustomerPicker from './CustomerPicker.vue';
import FormField from './FormField.vue';
import Icon from './Icon.vue';
import KhqrCode from './KhqrCode.vue';
import Modal from './Modal.vue';

const emit = defineEmits(['close', 'paid']);
const form = reactive({ mode: 'cash', usd: '', khr: '', name: '', phone: '', riel: startRiel().khqr });
const error = ref('');
const busy = ref(false);
const choosing = ref(false);

// Either code takes money from any bank's app: the choice is where the money goes.
const code = computed(() => (shop.settings[KHQR_SETTINGS[form.mode]] && total.value > 0 ? `/api/admin/khqr?amount=${total.value}` : null));

const modes = [...Object.entries(PAYMENTS), ['debt', 'ជំពាក់']];
const typed = computed(() => form.usd !== '' || form.khr !== '');
const change = computed(() => changeFor(total.value, form.usd, form.khr));
const short = computed(() => form.mode === 'cash' && typed.value && change.value.usd < 0);
const notes = computed(() => [5, 10, 20, 50, 100].filter((n) => n > total.value).slice(0, 3));

function give(amount) {
    form.usd = amount;
    form.khr = '';
}

function choose(customer) {
    cart.customer = customer;
    choosing.value = false;
}

// A name and phone number typed here that are both a customer's with a discount choose that customer.
let wait;
watch(() => [form.name, form.phone], () => {
    clearTimeout(wait);
    const [name, phone] = [form.name.trim(), form.phone.trim()];
    if (!name || phone.replace(/\D/g, '').length < 8) return;
    wait = setTimeout(async () => {
        const found = await api.get('admin/customers/match', { name, phone }).catch(() => null);
        if (found?.customer && !busy.value && !cart.customer && form.name.trim() === name && form.phone.trim() === phone) cart.customer = found.customer;
    }, 500);
});
onBeforeUnmount(() => clearTimeout(wait));

// ABA writes every payment in the shop's Telegram group. When the money for the code on the screen is there, the sale finishes by itself.
const bank = reactive({ watching: false, earlier: null, website: false });
const asking = computed(() => (form.mode === 'aba' && code.value ? { amount: total.value, in_riel: form.riel } : null));
let shownAt;
let timer;
const PATIENCE = 15 * 60000; // a forgotten window must not keep the server awake
async function look(asked) {
    const found = await api.get('admin/khqr/payment', { ...asked, waited: Math.round((Date.now() - shownAt) / 1000) }).catch(() => null);
    if (asked !== asking.value || !shownAt) return;
    if (found) Object.assign(bank, { watching: found.watching, earlier: found.earlier ?? null, website: found.website ?? false });
    if (found && !found.watching) return;
    if (Date.now() - shownAt > PATIENCE) return void (bank.watching = false);
    if (found?.payment && !busy.value) await pay(found.payment.id);
    if (asked === asking.value && shownAt) timer = setTimeout(look, 2000, asked);
}
watch(asking, (asked) => {
    clearTimeout(timer);
    Object.assign(bank, { watching: false, earlier: null, website: false });
    shownAt = Date.now();
    if (asked) look(asked);
}, { immediate: true });
onBeforeUnmount(() => { shownAt = null; clearTimeout(timer); });

/** The sale as the server will write it (RecordSale), for the screen and the receipt. */
function shown(payload) {
    const inRiel = form.mode === 'cash' ? payload.received_khr > 0 && !payload.received_usd : payload.in_riel;
    return {
        ...payload,
        in_riel: inRiel,
        exchange_rate: inRiel || form.mode === 'cash' ? payload.exchange_rate : null,
        subtotal: cart.items.reduce((sum, i) => sum + Math.round(lineTotal(i) * 100), 0) / 100,
        total: total.value,
        customer: payload.customer_name || payload.customer_phone ? { name: payload.customer_name || payload.customer_phone } : null,
        items: cart.items.map((i, n) => ({ ...payload.items[n], id: i.id, product_name: i.name, line_total: lineTotal(i) })),
    };
}

async function pay(payment = null) {
    if (busy.value) return;
    busy.value = true;
    error.value = '';
    // No amount typed means the customer gave the exact money.
    const cash = form.mode === 'cash' ? { received_usd: Number(typed.value ? form.usd || 0 : total.value), received_khr: Number(form.khr || 0) } : {};
    const payload = {
        items: cart.items.map((i) => ({ product_id: i.id, name: i.name, quantity: i.quantity, free_quantity: promo.value.free.get(i.id) ?? 0, unit_price: i.price, discount: lineDiscount(i) })),
        discount: discount.value,
        // A customer who was added without Internet has no number here yet.
        ...(cart.customer?.id ? { customer_id: cart.customer.id } : {}),
        customer_name: cart.customer?.name ?? form.name.trim(),
        customer_phone: cart.customer ? cart.customer.phone : form.phone.trim(),
        channel: 'shop',
        below_zero: true,
        payment_method: form.mode === 'debt' ? 'cash' : form.mode,
        status: form.mode === 'debt' ? 'unpaid' : 'paid',
        in_riel: Boolean(code.value) && form.riel,
        exchange_rate: rate(),
        ...cash,
    };
    try {
        emit('paid', await (payment ? sellNow({ ...payload, bank_payment_id: payment }) : sell(payload, shown(payload))));
    } catch (e) {
        // Another till was faster with the same amount: keep waiting for ours.
        if (!e.errors?.bank_payment_id) error.value = e.message;
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <Modal title="គិតលុយ" :wide="Boolean(code)" @close="emit('close')">
        <div :class="code && 'grid items-start gap-5 md:grid-cols-[1fr_20rem]'">
        <form class="space-y-4" @submit.prevent="bank.watching || pay()">
            <p class="num flex items-baseline justify-between"><span>ត្រូវបង់</span><span class="text-right"><b class="block text-3xl leading-tight">{{ usd(total) }}</b><span class="text-soft">{{ khr(total) }}</span></span></p>
            <p v-if="linesDiscount" class="num flex justify-between font-medium text-good"><span>បញ្ចុះលើទំនិញ</span><span>−{{ usd(linesDiscount) }}</span></p>
            <p v-if="customerDiscount" class="num flex justify-between font-medium text-good"><span>បានបញ្ចុះតម្លៃ {{ cart.customer.discount }}%</span><span>−{{ usd(customerDiscount) }}</span></p>
            <p v-if="extraDiscount" class="num flex justify-between font-medium text-good"><span>{{ customerDiscount ? 'បញ្ចុះថែម' : 'បានបញ្ចុះតម្លៃ' }}{{ cart.unit === '$' ? '' : ` ${cart.extra}%` }}</span><span>−{{ usd(extraDiscount) }}</span></p>
            <p v-if="!discountOk" class="text-[15px] text-bad" role="alert">បញ្ចុះតម្លៃច្រើនពេក</p>

            <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                <label v-for="[key, text] in modes" :key="key" class="flex min-h-12 cursor-pointer items-center justify-center rounded-lg border px-2 text-[15px] font-medium has-focus-visible:outline-2" :class="form.mode === key ? 'border-ink bg-ink text-white' : 'border-line'">
                    <input v-model="form.mode" type="radio" :value="key" class="sr-only">{{ text }}
                </label>
            </div>

            <template v-if="form.mode === 'cash'">
                <div class="grid grid-cols-4 gap-2">
                    <button type="button" class="btn btn-line px-1" @click="give(total)">គត់</button>
                    <button v-for="n in notes" :key="n" type="button" class="btn btn-line num px-1" @click="give(n)">${{ n }}</button>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <FormField v-slot="{ id }" label="ទទួលជាដុល្លារ ($)"><input :id="id" v-model="form.usd" type="number" min="0" step="0.01" inputmode="decimal" class="field num text-lg" autofocus></FormField>
                    <FormField v-slot="{ id }" label="ទទួលជារៀល (៛)"><input :id="id" v-model="form.khr" type="number" min="0" step="100" inputmode="numeric" class="field num text-lg"></FormField>
                </div>
                <div v-if="typed" class="num rounded-lg px-4 py-3" :class="short ? 'bg-bad-bg text-bad' : 'bg-good-bg text-good'">
                    <p class="flex items-baseline justify-between"><span>{{ short ? 'នៅខ្វះ' : 'ប្រាក់អាប់' }}</span><b class="text-2xl">{{ usd(Math.abs(change.usd)) }}</b></p>
                    <p class="text-right">{{ khr(Math.abs(change.usd)) }}<template v-if="change.dollars && change.riel"> ឬ ${{ change.dollars }} + {{ riel(change.riel) }}</template></p>
                </div>
            </template>

            <div v-if="cart.customer" class="flex items-center justify-between gap-3 rounded-lg border border-line py-1.5 pr-1.5 pl-4">
                <span class="min-w-0"><span class="block font-medium wrap-break-word">{{ cart.customer.name }}</span><span v-if="cart.customer.phone" class="num block text-sm text-soft">{{ cart.customer.phone }}</span></span>
                <button type="button" class="btn btn-line px-4" @click="choosing = true">ប្ដូរ</button>
            </div>
            <div v-else class="grid grid-cols-2 gap-3">
                <button type="button" class="btn btn-line col-span-2" @click="choosing = true"><Icon name="users" />ជ្រើសពីបញ្ជីអតិថិជន</button>
                <FormField v-slot="{ id }" label="ឈ្មោះអតិថិជន"><input :id="id" v-model="form.name" class="field" maxlength="150" :required="form.mode === 'debt'" :placeholder="form.mode === 'debt' ? '' : 'មិនចាំបាច់'"></FormField>
                <FormField v-slot="{ id }" label="លេខទូរស័ព្ទ"><input :id="id" v-model="form.phone" type="tel" class="field" maxlength="30" placeholder="មិនចាំបាច់"></FormField>
            </div>

            <AutoPrint v-if="form.mode !== 'debt'" />
            <p v-if="error" class="rounded-lg bg-bad-bg px-3 py-2 text-[15px] text-bad" role="alert">{{ error }}</p>
            <template v-if="bank.watching">
                <p class="flex items-center gap-3 rounded-lg bg-mist px-4 py-3 font-medium" role="status"><span class="size-3 shrink-0 animate-pulse rounded-full bg-good"></span>{{ busy ? 'ប្រាក់ចូលហើយ កំពុងរក្សាទុក…' : 'កំពុងរង់ចាំប្រាក់ចូល ABA… វានឹងបិទខ្លួនឯង' }}</p>
                <div v-if="bank.earlier" class="num rounded-lg border border-line px-4 py-3 text-[15px]">
                    <p v-if="bank.website">ប្រាក់ <b>{{ bank.earlier.money }}</b> ចូលហើយ ពី {{ bank.earlier.payer }}។ ប៉ុន្តែមានភ្ញៀវលើ Website កំពុងបង់ចំនួនដូចគ្នា។ តើជាប្រាក់របស់ភ្ញៀវនៅមុខអ្នកមែនទេ?</p>
                    <p v-else>មានប្រាក់ <b>{{ bank.earlier.money }}</b> ចូលមុនបើក QR នេះ ({{ dateTime(bank.earlier.paid_at).slice(-5) }}) ពី {{ bank.earlier.payer }}</p>
                    <button type="button" class="btn btn-line mt-2 w-full" :disabled="busy || !discountOk" @click="pay(bank.earlier.id)">ប្រើប្រាក់នេះ</button>
                </div>
                <button type="button" class="btn btn-line w-full" :disabled="busy || !discountOk" @click="pay()">ខ្ញុំបានពិនិត្យខ្លួនឯង — បង់រួច</button>
            </template>
            <button v-else class="btn btn-dark min-h-13 w-full text-lg" :disabled="busy || short || !discountOk">{{ busy ? 'កំពុងរក្សាទុក…' : form.mode === 'debt' ? 'កត់ជំពាក់' : 'បង់រួច' }}</button>
        </form>
        <KhqrCode v-if="code" v-model:riel="form.riel" :url="code" :bank="form.mode" :total="total" :trouble="net.online ? undefined : 'អត់ Internet ដូច្នេះបង្ហាញ QR មិនបាន។ សូមឱ្យភ្ញៀវស្កេន QR លើតុ ហើយពិនិត្យប្រាក់ចូលសិន មុនចុច «បង់រួច»។'" class="max-md:-order-1" />
        </div>
    </Modal>
    <CustomerPicker v-if="choosing" :selected="cart.customer" @close="choosing = false" @pick="choose" />
</template>
