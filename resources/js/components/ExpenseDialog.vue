<script setup>
import { computed, reactive, ref } from 'vue';
import api from '../api';
import { isoDay, rate, usd } from '../format';
import { toast, toastError } from '../store';
import FormField from './FormField.vue';
import Modal from './Modal.vue';

/** Writes down what the shop spent, or corrects it. */
const props = defineProps({ expense: { type: Object, default: null }, day: { type: String, default: '' } }); // day: the one a new expense starts with
const emit = defineEmits(['close', 'saved']);

const today = isoDay();
const old = props.expense;
const form = reactive({
    amount: old ? old.riel ?? old.amount : '',
    currency: old?.riel ? 'khr' : 'usd',
    spent_on: old?.spent_on ?? (props.day || today),
    note: old?.note ?? '',
});
const errors = ref({});
const busy = ref(false);
const removing = ref(false);
const inDollars = computed(() => (form.currency === 'khr' && form.amount > 0 && form.amount !== old?.riel ? `= ${usd(form.amount / rate())}` : ''));
const box = ref(null);

/** 5 dollars must not turn into 5 riel by one tap, so the number is typed again. */
function change(to) {
    if (form.currency !== to) Object.assign(form, { currency: to, amount: '' });
    box.value.focus();
}

async function run(action, message) {
    busy.value = true;
    try {
        await action();
        toast(message);
        emit('saved');
        emit('close');
    } catch (e) {
        errors.value = e.errors ?? {};
        toastError(e);
    } finally {
        busy.value = false;
    }
}
const save = () => run(() => (old ? api.put(`admin/expenses/${old.id}`, form) : api.post('admin/expenses', form)), 'បានកត់ត្រាចំណាយ');
const remove = () => run(() => api.delete(`admin/expenses/${old.id}`), 'បានលុបចំណាយ');
</script>

<template>
    <Modal :title="removing ? 'លុបចំណាយនេះ?' : old ? 'កែចំណាយ' : 'បន្ថែមចំណាយ'" @close="emit('close')">
        <template v-if="removing">
            <p>ចំណាយ {{ usd(old.amount) }}<template v-if="old.note"> «{{ old.note }}»</template> នឹងត្រូវលុប ហើយប្រាក់នេះត្រឡប់ចូលចំណូលសល់វិញ។</p>
            <div class="mt-5 flex justify-end gap-2"><button type="button" class="btn btn-line" @click="removing = false">មិនលុប</button><button type="button" class="btn btn-bad" :disabled="busy" @click="remove">លុបចំណាយ</button></div>
        </template>
        <form v-else class="space-y-4" @submit.prevent="save">
            <FormField v-slot="{ id }" label="ចំនួនប្រាក់" :error="errors.amount" :hint="inDollars">
                <span class="flex items-center gap-2">
                    <input :id="id" ref="box" v-model="form.amount" type="number" :min="form.currency === 'khr' ? 100 : 0.01" :step="form.currency === 'khr' ? 1 : 0.01" :inputmode="form.currency === 'khr' ? 'numeric' : 'decimal'" class="field num min-w-0 text-xl font-medium" required autofocus>
                    <span class="flex shrink-0 overflow-hidden rounded-lg border border-line" role="group" aria-label="រូបិយប័ណ្ណ">
                        <button v-for="[key, sign] in [['usd', '$'], ['khr', '៛']]" :key="key" type="button" class="min-h-11 w-12 text-lg font-medium" :class="form.currency === key ? 'bg-ink text-white' : 'hover:bg-mist'" :aria-pressed="form.currency === key" @click="change(key)">{{ sign }}</button>
                    </span>
                </span>
            </FormField>
            <FormField v-slot="{ id }" label="Note" :error="errors.note"><textarea :id="id" v-model="form.note" rows="3" maxlength="500" class="field" placeholder="ឧ. ថ្លៃភ្លើង ថ្លៃឈ្នួល ថង់ប្លាស្ទិក" /></FormField>
            <FormField v-slot="{ id }" label="ថ្ងៃចំណាយ" :error="errors.spent_on"><input :id="id" v-model="form.spent_on" type="date" class="field" :max="today" required></FormField>
            <div class="flex gap-2">
                <button class="btn btn-dark flex-1" :disabled="busy">រក្សាទុក</button>
                <button v-if="old" type="button" class="btn btn-bad" @click="removing = true">លុប</button>
            </div>
        </form>
    </Modal>
</template>
