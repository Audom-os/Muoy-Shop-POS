<script setup>
import { computed, reactive, ref } from 'vue';
import api from '../../api';
import FormField from '../../components/FormField.vue';
import TelegramLink from '../../components/TelegramLink.vue';
import { PAYWAY } from '../../payway';
import { auth, isOwner, loadShop, may, shop, toast, toastError } from '../../store';

const form = reactive({});
const errors = ref({});
const account = reactive({ name: auth.user.name, email: auth.user.email, current_password: '', password: '', password_confirmation: '' });
const accountErrors = ref({});
const busy = ref('');
const ready = ref(false);
// Kept as one text, "abapay_khqr,cards".
const methods = computed({
    get: () => (form.payway_methods ?? '').split(',').filter(Boolean),
    set: (list) => { form.payway_methods = list.join(','); },
});

loadShop().then(() => { Object.assign(form, shop.settings); ready.value = true; }).catch(toastError);

const fields = [
    ['shop_name', 'ឈ្មោះហាង'], ['tagline', 'ពាក្យស្លោក'], ['phone', 'លេខទូរស័ព្ទ'], ['hours', 'ម៉ោងបើក', 'ឧ. ច័ន្ទ–អាទិត្យ 8:00–20:00'],
    ['address', 'អាសយដ្ឋាន'], ['telegram', 'តំណ Telegram', 'https://t.me/…'], ['facebook', 'តំណ Facebook', 'https://facebook.com/…'], ['tiktok', 'តំណ TikTok', 'https://www.tiktok.com/@…'],
];

async function saveShop() {
    busy.value = 'shop';
    errors.value = {};
    try {
        shop.settings = await api.put('admin/settings', form);
        toast('បានរក្សាទុកព័ត៌មានហាង');
    } catch (e) {
        errors.value = e.errors ?? {};
        toastError(e);
    } finally {
        busy.value = '';
    }
}

async function saveAccount() {
    busy.value = 'account';
    accountErrors.value = {};
    try {
        auth.user = (await api.put('account', account)).user;
        Object.assign(account, { current_password: '', password: '', password_confirmation: '' });
        toast('បានរក្សាទុកគណនី');
    } catch (e) {
        accountErrors.value = e.errors ?? {};
        toastError(e);
    } finally {
        busy.value = '';
    }
}
</script>

<template>
    <div class="grid items-start gap-5" :class="may('settings') ? 'lg:grid-cols-[1.5fr_1fr]' : 'mx-auto max-w-xl'">
        <form v-if="may('settings')" class="panel p-5" @submit.prevent="saveShop">
            <h2 class="text-lg">ព័ត៌មានហាង</h2>
            <p class="mb-4 text-[15px] text-soft">បង្ហាញលើ Website និងវិក្កយបត្រ</p>
            <p v-if="!ready" class="py-10 text-center text-soft">កំពុងផ្ទុក…</p>
            <template v-else>
                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField v-for="[key, label, placeholder] in fields" :key="key" v-slot="{ id }" :label="label" :error="errors[key]"><input :id="id" v-model="form[key]" class="field" :placeholder="placeholder"></FormField>
                    <FormField v-slot="{ id }" label="អត្រាប្ដូរប្រាក់ ($1 = ៛)" :error="errors.exchange_rate"><input :id="id" v-model="form.exchange_rate" type="number" min="1" step="1" class="field num" required></FormField>
                </div>
                <h3 class="mt-6 text-base">ការបញ្ជាទិញលើ Website</h3>
                <p class="mb-3 text-[15px] text-soft">ទុកទទេ បើចង់ប្រាប់ភ្ញៀវដោយខ្លួនឯង។ វាយ 0 សម្រាប់ដឹកឥតគិតថ្លៃ។</p>
                <div class="grid gap-4 sm:grid-cols-3">
                    <FormField v-slot="{ id }" label="ថ្លៃដឹកក្នុងសៀមរាប ($)" :error="errors.delivery_siem_reap"><input :id="id" v-model="form.delivery_siem_reap" type="number" min="0" step="0.01" class="field num"></FormField>
                    <FormField v-slot="{ id }" label="ថ្លៃដឹកតាមខេត្ត ($)" :error="errors.delivery_province"><input :id="id" v-model="form.delivery_province" type="number" min="0" step="0.01" class="field num"></FormField>
                    <FormField v-slot="{ id }" label="ប្ដូរ/សងបានក្នុង (ថ្ងៃ)" :error="errors.return_days"><input :id="id" v-model="form.return_days" type="number" min="0" step="1" class="field num"></FormField>
                </div>
                <FormField v-if="isOwner" v-slot="{ id }" class="mt-4" label="KHQR របស់ហាង" hint="អត្ថបទក្នុង QR របស់ហាង។ ភ្ញៀវដែលផ្ញើការបញ្ជាទិញក្នុង Telegram ទទួល QR នេះដោយមានតម្លៃស្រាប់។ ទុកទទេ ដើម្បីបិទ។" :error="errors.shop_khqr"><textarea :id="id" v-model.trim="form.shop_khqr" rows="3" class="field break-all" spellcheck="false" /></FormField>
                <label v-if="isOwner" class="mt-4 flex gap-3">
                    <input v-model="form.pay_on_website" type="checkbox" true-value="1" false-value="" class="mt-1.5 size-4 shrink-0 accent-ink">
                    <span>ឱ្យភ្ញៀវជ្រើសវិធីបង់ប្រាក់លើ Website<span class="block text-sm text-soft">បើបិទ ភ្ញៀវផ្ញើការបញ្ជាទិញតាម Telegram ហើយបង់ប្រាក់ជាមួយហាងនៅទីនោះ។</span></span>
                </label>
                <FormField v-if="isOwner && form.pay_on_website" v-slot="{ id }" class="mt-4" label="តំណ ABA PayWay" hint="ភ្ញៀវបង់ប្រាក់តាមតំណនេះ។ ទុកទទេ ដើម្បីបិទ។" :error="errors.payway_link"><input :id="id" v-model="form.payway_link" class="field" placeholder="https://link.payway.com.kh/…"></FormField>
                <fieldset v-if="isOwner && form.pay_on_website && form.payway_link" class="mt-4">
                    <legend class="label">វិធីបង់ប្រាក់ដែល ABA បានអនុម័តឱ្យហាង</legend>
                    <div class="grid gap-x-4 sm:grid-cols-2">
                        <label v-for="(m, key) in PAYWAY" :key="key" class="flex min-h-11 items-center gap-3 text-[15px]"><input v-model="methods" type="checkbox" :value="key" class="size-4 accent-ink">{{ m.title }}</label>
                    </div>
                    <p class="text-sm text-soft">Logo ដែលបានជ្រើសនឹងបង្ហាញក្នុងកន្ត្រក និងខាងក្រោម Website។</p>
                </fieldset>
                <button class="btn btn-dark mt-5" :disabled="busy === 'shop'">រក្សាទុកព័ត៌មានហាង</button>
            </template>
        </form>

        <div class="space-y-5">
            <form class="panel space-y-4 p-5" @submit.prevent="saveAccount">
                <h2 class="text-lg">គណនីរបស់ខ្ញុំ</h2>
                <FormField v-slot="{ id }" label="ឈ្មោះ" :error="accountErrors.name"><input :id="id" v-model="account.name" class="field" required></FormField>
                <FormField v-slot="{ id }" label="អ៊ីមែល" :error="accountErrors.email"><input :id="id" v-model="account.email" type="email" class="field" autocomplete="username" required></FormField>
                <FormField v-slot="{ id }" label="ពាក្យសម្ងាត់ថ្មី" hint="ទុកទទេ បើមិនប្ដូរ។ យ៉ាងតិច 8 តួ។" :error="accountErrors.password"><input :id="id" v-model="account.password" type="password" minlength="8" class="field" autocomplete="new-password"></FormField>
                <FormField v-if="account.password" v-slot="{ id }" label="វាយពាក្យសម្ងាត់ថ្មីម្ដងទៀត"><input :id="id" v-model="account.password_confirmation" type="password" class="field" autocomplete="new-password" required></FormField>
                <FormField v-slot="{ id }" label="ពាក្យសម្ងាត់បច្ចុប្បន្ន" :error="accountErrors.current_password"><input :id="id" v-model="account.current_password" type="password" class="field" autocomplete="current-password" required></FormField>
                <button class="btn btn-dark" :disabled="busy === 'account'">រក្សាទុកគណនី</button>
            </form>
            <TelegramLink v-if="auth.user.telegram !== null" />
        </div>
    </div>
</template>
