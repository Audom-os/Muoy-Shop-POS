<script setup>
import { computed, reactive, ref } from 'vue';
import api from '../api';
import { toast } from '../store';
import FormField from './FormField.vue';
import Modal from './Modal.vue';
import ProductImage from './ProductImage.vue';

const props = defineProps({ product: { type: Object, required: true } });
const emit = defineEmits(['close', 'saved']);
// An item in several colours: each has its own stock, so the colour comes first.
const colours = props.product.colours?.length > 1 ? props.product.colours : null;
const chosen = ref(colours ? null : props.product);
const form = reactive({ type: 'in', quantity: '', note: '' });
const error = ref('');
const busy = ref(false);
const after = computed(() => {
    if (form.quantity === '' || !chosen.value) return null;
    return form.type === 'in' ? chosen.value.stock + Number(form.quantity) : Number(form.quantity);
});

async function save() {
    busy.value = true;
    error.value = '';
    try {
        const product = await api.post(`admin/products/${chosen.value.id}/stock`, form);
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
            <fieldset v-if="colours">
                <legend class="mb-2">{{ product.title }} — <b>ជ្រើសពណ៌</b></legend>
                <div class="grid max-h-72 gap-2 overflow-y-auto">
                    <label v-for="c in colours" :key="c.id" class="flex cursor-pointer items-center gap-3 rounded-lg border p-2 has-focus-visible:outline-2" :class="chosen === c ? 'border-ink ring-1 ring-ink' : 'border-line'">
                        <input v-model="chosen" type="radio" name="colour" :value="c" class="sr-only">
                        <ProductImage :src="c.images?.[0]" :icon="product.category.icon" class="w-12 shrink-0 rounded" />
                        <span class="min-w-0 flex-1 text-[15px] wrap-break-word">{{ c.variant || c.sku }}</span>
                        <span class="num pr-1 text-[15px] font-medium" :class="c.stock <= 0 && 'text-bad'">{{ c.stock }}</span>
                    </label>
                </div>
            </fieldset>
            <p v-else>{{ product.name }}<span class="num block text-[15px] text-soft">ស្តុកបច្ចុប្បន្ន {{ product.stock }}</span></p>
            <template v-if="chosen">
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
            </template>
        </form>
    </Modal>
</template>
