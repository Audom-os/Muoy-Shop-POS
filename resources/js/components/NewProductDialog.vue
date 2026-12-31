<script setup>
import { reactive, ref } from 'vue';
import api from '../api';
import { may, shop, toastError } from '../store';
import FormField from './FormField.vue';
import Modal from './Modal.vue';
import PhotoPicker from './PhotoPicker.vue';

/** Adds an item in the middle of a sale. Only what the till needs; the rest can be filled in later under «ទំនិញ». */
const props = defineProps({ typed: { type: String, default: '' }, category: { type: [Number, String], default: '' } });
const emit = defineEmits(['close', 'saved']);

const isBarcode = /^\d{6,}$/.test(props.typed); // from a scanner; anything else is a name
const form = reactive({ name: isBarcode ? '' : props.typed, sku: isBarcode ? props.typed : '', category_id: props.category, price: '', cost: '', stock: 1, images: [], is_visible: false });
const errors = ref({});
const busy = ref(false);
const uploading = ref(0);

async function save() {
    busy.value = true;
    errors.value = {};
    try {
        const { sku } = await api.post('admin/products', { ...form, sku: form.sku || null, cost: form.cost === '' ? 0 : form.cost, stock: form.stock === '' ? 0 : form.stock, low_stock: 3, is_featured: false });
        emit('saved', sku);
    } catch (e) {
        errors.value = e.errors ?? {};
        toastError(e);
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <Modal title="បន្ថែមទំនិញថ្មី" @close="emit('close')">
        <form class="space-y-4" @submit.prevent="save">
            <FormField v-slot="{ id }" label="ឈ្មោះទំនិញ" :error="errors.name"><input :id="id" v-model="form.name" class="field" maxlength="150" required :autofocus="!form.name"></FormField>
            <FormField v-slot="{ id }" label="ប្រភេទ" :error="errors.category_id">
                <select :id="id" v-model="form.category_id" class="field" required><option value="" disabled>ជ្រើសប្រភេទ</option><option v-for="c in shop.categories" :key="c.id" :value="c.id">{{ c.name }}</option></select>
            </FormField>
            <div class="grid grid-cols-2 gap-4">
                <FormField v-slot="{ id }" label="តម្លៃលក់ ($)" :error="errors.price"><input :id="id" v-model="form.price" type="number" min="0" step="0.01" inputmode="decimal" class="field num" required :autofocus="Boolean(form.name)"></FormField>
                <FormField v-if="may('cost')" v-slot="{ id }" label="ថ្លៃដើម ($)" :error="errors.cost"><input :id="id" v-model="form.cost" type="number" min="0" step="0.01" inputmode="decimal" class="field num" placeholder="បំពេញក្រោយក៏បាន"></FormField>
                <FormField v-if="may('stock')" v-slot="{ id }" label="ចំនួនក្នុងស្តុក" :error="errors.stock"><input :id="id" v-model="form.stock" type="number" min="0" step="1" inputmode="numeric" class="field num"></FormField>
                <FormField v-slot="{ id }" label="កូដ / Barcode" :error="errors.sku"><input :id="id" v-model="form.sku" class="field" maxlength="50" placeholder="ទុកទទេក៏បាន" @keydown.enter.prevent></FormField>
            </div>
            <div><p class="label">រូបភាព (មិនចាំបាច់)</p><PhotoPicker :images="form.images" @uploading="(n) => { uploading += n; }" /></div>
            <label class="flex min-h-11 cursor-pointer items-center gap-3"><input v-model="form.is_visible" type="checkbox" class="size-5 accent-ink">បង្ហាញលើ Website ដែរ</label>
            <button class="btn btn-dark min-h-13 w-full text-lg" :disabled="busy || uploading > 0">{{ busy ? 'កំពុងរក្សាទុក…' : uploading > 0 ? 'កំពុងបញ្ចូលរូប…' : 'រក្សាទុក និងដាក់ចូលកន្ត្រក' }}</button>
        </form>
    </Modal>
</template>
