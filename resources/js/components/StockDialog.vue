<script setup>
import { computed, reactive, ref } from 'vue';
import api from '../api';
import { toast } from '../store';
import FormField from './FormField.vue';
import Modal from './Modal.vue';

const props = defineProps({ product: { type: Object, required: true } });
const emit = defineEmits(['close', 'saved']);
const form = reactive({ type: 'in', quantity: '', note: '' });
const error = ref('');
const busy = ref(false);
const after = computed(() => {
    if (form.quantity === '') return null;
    return form.type === 'in' ? props.product.stock + Number(form.quantity) : Number(form.quantity);
});

async function save() {
    busy.value = true;
    error.value = '';
    try {
        const product = await api.post(`admin/products/${props.product.id}/stock`, form);
        toast(`ស្តុកថ្មី៖ ${product.stock}`);
        emit('saved', product);
    } catch (e) {
        error.value = e.message;
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <Modal title="កែស្តុក" @close="emit('close')">
        <form class="space-y-4" @submit.prevent="save">
            <p>{{ product.name }}<span class="num block text-[15px] text-soft">ស្តុកបច្ចុប្បន្ន {{ product.stock }}</span></p>
            <div class="grid grid-cols-2 gap-2">
                <label v-for="[key, text] in [['in', 'ទំនិញចូលថ្មី'], ['adjust', 'រាប់ស្តុកឡើងវិញ']]" :key="key" class="cursor-pointer rounded-lg border px-3 py-2.5 text-center text-[15px] has-focus-visible:outline-2" :class="form.type === key ? 'border-ink bg-ink text-white' : 'border-line'">
                    <input v-model="form.type" type="radio" :value="key" class="sr-only">{{ text }}
                </label>
            </div>
            <FormField v-slot="{ id }" :label="form.type === 'in' ? 'ចំនួនដែលចូលបន្ថែម' : 'ចំនួនពិតដែលរាប់បាន'" :hint="after === null ? '' : `ស្តុកក្រោយរក្សាទុក៖ ${after}`" :error="error">
                <input :id="id" v-model="form.quantity" type="number" :min="form.type === 'in' ? 1 : 0" step="1" class="field num" required autofocus>
            </FormField>
            <FormField v-slot="{ id }" label="កំណត់ចំណាំ"><input :id="id" v-model="form.note" class="field" maxlength="255" placeholder="ឧ. ទិញពីអ្នកផ្គត់ផ្គង់ ឬខូចខាត"></FormField>
            <button class="btn btn-dark w-full" :disabled="busy">រក្សាទុក</button>
        </form>
    </Modal>
</template>
