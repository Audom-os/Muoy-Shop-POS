<script setup>
import { computed, reactive, ref } from 'vue';
import api from '../../api';
import AccessoryArt from '../../components/AccessoryArt.vue';
import FormField from '../../components/FormField.vue';
import Icon from '../../components/Icon.vue';
import Modal from '../../components/Modal.vue';
import ProductImage from '../../components/ProductImage.vue';
import { ICONS } from '../../format';
import { onLive } from '../../live';
import { loadShop, toast, toastError } from '../../store';

const list = ref(null);
const form = reactive({ id: null, name: '', icon: 'other', sort_order: 0 });
const open = ref(false);
const errors = ref({});
const busy = ref(false);

const load = () => api.get('admin/categories').then((c) => { list.value = c; }).catch(toastError);
load();
onLive('admin', () => api.get('admin/categories').then((c) => { list.value = c; }).catch(() => {}));

function edit(c) {
    Object.assign(form, c ? { id: c.id, name: c.name, icon: c.icon, sort_order: c.sort_order } : { id: null, name: '', icon: 'other', sort_order: (list.value?.length ?? 0) + 1 });
    errors.value = {};
    open.value = true;
}

async function run(action, message) {
    busy.value = true;
    try {
        await action();
        open.value = false;
        toast(message);
        await Promise.all([load(), loadShop()]);
    } catch (e) {
        errors.value = e.errors ?? {};
        toastError(e);
    } finally {
        busy.value = false;
    }
}
const save = () => run(() => (form.id ? api.put(`admin/categories/${form.id}`, form) : api.post('admin/categories', form)), 'បានរក្សាទុកប្រភេទ');
const remove = () => run(() => api.delete(`admin/categories/${form.id}`), 'បានលុបប្រភេទ');
const total = computed(() => list.value?.reduce((sum, c) => sum + c.products_count, 0) ?? 0);
const countOf = (id) => list.value.find((c) => c.id === id)?.products_count ?? 0;
</script>

<template>
    <div class="space-y-4">
        <div class="flex items-center justify-between gap-4 panel p-4">
            <div>
                <p v-if="list" class="num font-medium">{{ list.length }} ប្រភេទ · ទំនិញ {{ total.toLocaleString('en-US') }} មុខ</p>
                <p class="text-[15px] text-soft">ចុចលើប្រភេទ ដើម្បីមើលទំនិញរបស់វា</p>
            </div>
            <button type="button" class="btn btn-line shrink-0 border-ink" @click="edit(null)"><Icon name="plus" />បន្ថែម</button>
        </div>
        <p v-if="!list" class="py-16 text-center text-soft">កំពុងផ្ទុក…</p>
        <p v-else-if="!list.length" class="py-16 text-center text-soft">មិនទាន់មានប្រភេទទេ</p>
        <ul v-else class="card-grid">
            <li v-for="c in list" :key="c.id" class="card flex flex-col overflow-hidden hover:border-ink">
                <RouterLink :to="{ name: 'products', query: { category: c.id } }" tabindex="-1" aria-hidden="true">
                    <ProductImage :src="c.photo" :icon="c.icon" class="aspect-4/3! w-full" />
                </RouterLink>
                <div class="flex flex-1 items-center gap-1 py-2 pr-1.5 pl-3">
                    <RouterLink :to="{ name: 'products', query: { category: c.id } }" class="min-w-0 flex-1 py-1 hover:underline hover:underline-offset-4">
                        <span class="block leading-snug font-medium">{{ c.name }}</span>
                        <span class="num text-sm text-soft">{{ c.products_count }} មុខ</span>
                    </RouterLink>
                    <button type="button" class="icon-btn" :aria-label="`កែ ${c.name}`" @click="edit(c)"><Icon name="edit" /></button>
                </div>
            </li>
        </ul>
        <Modal v-if="open" :title="form.id ? 'កែប្រភេទ' : 'បន្ថែមប្រភេទ'" @close="open = false">
            <form class="space-y-4" @submit.prevent="save">
                <FormField v-slot="{ id }" label="ឈ្មោះ" :error="errors.name"><input :id="id" v-model="form.name" class="field" maxlength="100" required autofocus></FormField>
                <fieldset>
                    <legend class="label">រូបតំណាង <span class="font-normal text-soft">(ប្រើពេលទំនិញគ្មានរូបថត)</span></legend>
                    <div class="grid grid-cols-5 gap-2">
                        <label v-for="(text, key) in ICONS" :key="key" class="flex cursor-pointer flex-col items-center rounded-lg border p-2 text-xs has-focus-visible:outline-2" :class="form.icon === key ? 'border-ink ring-1 ring-ink' : 'border-line'">
                            <input v-model="form.icon" type="radio" :value="key" class="sr-only"><AccessoryArt :icon="key" class="size-9" />{{ text }}
                        </label>
                    </div>
                </fieldset>
                <FormField v-slot="{ id }" label="លំដាប់" hint="លេខតូចបង្ហាញមុន ក្នុង POS និង Website" :error="errors.sort_order"><input :id="id" v-model="form.sort_order" type="number" min="0" max="1000" class="field num" required></FormField>
                <div class="flex gap-2">
                    <button class="btn btn-dark flex-1" :disabled="busy">រក្សាទុក</button>
                    <button v-if="form.id" type="button" class="btn btn-bad" :disabled="busy || countOf(form.id) > 0" @click="remove">លុប</button>
                </div>
                <p v-if="form.id && countOf(form.id)" class="text-sm text-soft">លុបបានតែពេលគ្មានទំនិញក្នុងប្រភេទនេះ។</p>
            </form>
        </Modal>
    </div>
</template>
