<script setup>
import { computed, reactive, ref } from 'vue';
import api from '../api';
import { changeFor, khr, PAYMENTS, riel, usd } from '../format';
import { cart, total } from '../posCart';
import { shop } from '../store';
import CustomerPicker from './CustomerPicker.vue';
import FormField from './FormField.vue';
import Icon from './Icon.vue';
import Modal from './Modal.vue';

const emit = defineEmits(['close', 'paid']);
const form = reactive({ mode: 'cash', usd: '', khr: '', name: '', phone: '' });
const error = ref('');
const busy = ref(false);
const choosing = ref(false);

// The shop's code pays into its ABA account, whatever bank the customer uses.
const code = computed(() => (form.mode === 'aba' && shop.settings.shop_khqr && total.value > 0 ? `/api/admin/khqr?amount=${total.value}` : null));
const codeFailed = ref(false);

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

async function pay() {
    busy.value = true;
    error.value = '';
    // No amount typed means the customer gave the exact money.
    const cash = form.mode === 'cash' ? { received_usd: typed.value ? form.usd || 0 : total.value, received_khr: form.khr || 0 } : {};
    try {
        const sale = await api.post('admin/sales', {
            items: cart.items.map((i) => ({ product_id: i.id, quantity: i.quantity, unit_price: i.price })),
            discount: cart.discount || 0,
            ...(cart.customer ? { customer_id: cart.customer.id } : { customer_name: form.name, customer_phone: form.phone }),
            channel: 'shop',
            below_zero: true,
            payment_method: form.mode === 'debt' ? 'cash' : form.mode,
            status: form.mode === 'debt' ? 'unpaid' : 'paid',
            ...cash,
        });
        emit('paid', sale);
    } catch (e) {
        error.value = e.message;
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <Modal title="គិតលុយ" :wide="Boolean(code)" @close="emit('close')">
        <div :class="code && 'grid items-start gap-5 md:grid-cols-[1fr_20rem]'">
        <form class="space-y-4" @submit.prevent="pay">
            <p class="num flex items-baseline justify-between"><span>ត្រូវបង់</span><span class="text-right"><b class="block text-3xl leading-tight">{{ usd(total) }}</b><span class="text-soft">{{ khr(total) }}</span></span></p>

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
            <p v-else-if="form.mode !== 'debt'" class="rounded-lg bg-mist px-4 py-3 text-[15px]">ពិនិត្យថាប្រាក់ចូលគណនី {{ form.mode === 'aba' ? 'ABA' : 'ACLEDA' }} ហើយ សឹមចុច «បង់រួច»។<span v-if="code" class="mt-1 block">ភ្ញៀវស្កេន QR ដោយ app ធនាគារណាក៏បាន។ ចំនួនប្រាក់មានស្រាប់។</span></p>

            <div v-if="cart.customer" class="flex items-center justify-between gap-3 rounded-lg border border-line py-1.5 pr-1.5 pl-4">
                <span class="min-w-0"><span class="block font-medium wrap-break-word">{{ cart.customer.name }}</span><span v-if="cart.customer.phone" class="num block text-sm text-soft">{{ cart.customer.phone }}</span></span>
                <button type="button" class="btn btn-line px-4" @click="choosing = true">ប្ដូរ</button>
            </div>
            <div v-else class="grid grid-cols-2 gap-3">
                <button type="button" class="btn btn-line col-span-2" @click="choosing = true"><Icon name="users" />ជ្រើសពីបញ្ជីអតិថិជន</button>
                <FormField v-slot="{ id }" label="ឈ្មោះអតិថិជន"><input :id="id" v-model="form.name" class="field" maxlength="150" :required="form.mode === 'debt'" :placeholder="form.mode === 'debt' ? '' : 'មិនចាំបាច់'"></FormField>
                <FormField v-slot="{ id }" label="លេខទូរស័ព្ទ"><input :id="id" v-model="form.phone" type="tel" class="field" maxlength="30" placeholder="មិនចាំបាច់"></FormField>
            </div>

            <p v-if="error" class="rounded-lg bg-bad-bg px-3 py-2 text-[15px] text-bad" role="alert">{{ error }}</p>
            <button class="btn btn-dark min-h-13 w-full text-lg" :disabled="busy || short">{{ busy ? 'កំពុងរក្សាទុក…' : form.mode === 'debt' ? 'កត់ជំពាក់' : 'បង់រួច' }}</button>
        </form>
        <div v-if="code" class="max-md:-order-1">
            <p v-if="codeFailed" class="rounded-lg bg-bad-bg px-3 py-2 text-[15px] text-bad" role="alert">បង្ហាញ QR មិនបាន។ សូមប្រើ QR លើតុ ឬសាកម្ដងទៀត។</p>
            <img v-else :src="code" :alt="`KHQR ${usd(total)}`" width="907" height="1280" class="mx-auto h-auto w-full max-w-80 border border-line bg-mist" @error="codeFailed = true">
        </div>
        </div>
    </Modal>
    <CustomerPicker v-if="choosing" :selected="cart.customer" @close="choosing = false" @pick="choose" />
</template>
