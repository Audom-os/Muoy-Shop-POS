<script setup>
import { reactive, ref } from 'vue';
import api from '../../api';
import FormField from '../../components/FormField.vue';
import Icon from '../../components/Icon.vue';
import Modal from '../../components/Modal.vue';
import Pager from '../../components/Pager.vue';
import SearchBox from '../../components/SearchBox.vue';
import { usd } from '../../format';
import { may, toast, toastError } from '../../store';
import { usePage } from '../../usePage';

const filters = reactive({ search: '' });
const { page, loading, load, reload } = usePage('admin/customers', filters);
const form = reactive({ id: null, name: '', phone: '', address: '', note: '', discount: '' });
const dialog = ref(null); // 'edit' | 'delete'
const errors = ref({});
const busy = ref(false);

function edit(c) {
    for (const key of Object.keys(form)) form[key] = c?.[key] ?? (key === 'id' ? null : '');
    if (!form.discount) form.discount = ''; // an empty box reads easier than 0
    errors.value = {};
    dialog.value = 'edit';
}

async function run(action, message) {
    busy.value = true;
    try {
        await action();
        dialog.value = null;
        toast(message);
        reload();
    } catch (e) {
        errors.value = e.errors ?? {};
        toastError(e);
    } finally {
        busy.value = false;
    }
}
const save = () => run(() => (form.id ? api.put(`admin/customers/${form.id}`, form) : api.post('admin/customers', form)), 'បានរក្សាទុកអតិថិជន');
const remove = () => run(() => api.delete(`admin/customers/${form.id}`), 'បានលុបអតិថិជន');
</script>

<template>
    <div class="space-y-4">
        <div class="flex gap-3 panel p-4">
            <div class="min-w-0 flex-1"><SearchBox v-model="filters.search" placeholder="ឈ្មោះ ឬលេខទូរស័ព្ទ" aria-label="ស្វែងរកអតិថិជន" /></div>
            <button type="button" class="btn btn-line border-ink" @click="edit(null)"><Icon name="plus" />បន្ថែម</button>
        </div>
        <p v-if="!page" class="py-16 text-center text-soft">{{ loading ? 'កំពុងផ្ទុក…' : 'មិនអាចផ្ទុកបានទេ' }}</p>
        <p v-else-if="!page.data.length" class="py-16 text-center text-soft">រកមិនឃើញអតិថិជនទេ</p>
        <div v-else class="card-grid" :class="loading && 'opacity-60'">
            <article v-for="c in page.data" :key="c.id" class="card flex flex-col p-3 sm:p-4">
                <div class="flex items-start justify-between gap-1">
                    <h2 class="min-w-0 pt-1.5 text-base wrap-break-word">{{ c.name }}</h2>
                    <button v-if="may('customers_edit')" type="button" class="icon-btn -mt-0.5 -mr-1.5" :aria-label="`កែ ${c.name}`" @click="edit(c)"><Icon name="edit" /></button>
                </div>
                <p v-if="c.discount" class="num mb-1 w-fit rounded bg-good-bg px-2 py-0.5 text-sm font-medium text-good">បញ្ចុះតម្លៃ {{ c.discount }}%</p>
                <a v-if="c.phone" :href="`tel:${c.phone.replace(/\s/g, '')}`" class="num text-[15px] hover:underline">{{ c.phone }}</a>
                <p v-if="c.address" class="line-clamp-2 text-sm text-soft">{{ c.address }}</p>
                <p v-if="c.note" class="line-clamp-2 text-sm text-soft">{{ c.note }}</p>
                <dl class="num mt-auto pt-3 text-[15px]">
                    <div class="flex justify-between gap-2"><dt class="text-soft">ទិញ</dt><dd><RouterLink v-if="c.sales_count" :to="{ name: 'sales', query: { customer: c.id } }" class="link">{{ c.sales_count }} ដង</RouterLink><template v-else>0 ដង</template></dd></div>
                    <div class="flex justify-between gap-2"><dt class="text-soft">បានបង់</dt><dd class="font-medium">{{ usd(c.spent) }}</dd></div>
                    <div class="flex justify-between gap-2"><dt class="text-soft">ជំពាក់</dt><dd :class="c.owed > 0 && 'font-bold text-warn'">{{ usd(c.owed) }}</dd></div>
                </dl>
            </article>
        </div>
        <Pager :page="page" @go="load" />

        <Modal v-if="dialog === 'edit'" :title="form.id ? 'កែអតិថិជន' : 'បន្ថែមអតិថិជន'" @close="dialog = null">
            <form class="space-y-4" @submit.prevent="save">
                <FormField v-slot="{ id }" label="ឈ្មោះ" :error="errors.name"><input :id="id" v-model="form.name" class="field" maxlength="150" required autofocus></FormField>
                <FormField v-slot="{ id }" label="លេខទូរស័ព្ទ" :error="errors.phone"><input :id="id" v-model="form.phone" type="tel" class="field" maxlength="30"></FormField>
                <FormField v-slot="{ id }" label="អាសយដ្ឋាន" :error="errors.address"><input :id="id" v-model="form.address" class="field" maxlength="255"></FormField>
                <FormField v-if="may('customers_edit')" v-slot="{ id }" label="បញ្ចុះតម្លៃ (%)" :error="errors.discount" hint="ដកឱ្យស្រាប់ ពេលភ្ញៀវបញ្ជាទិញលើ Website ដោយឈ្មោះ និងលេខទូរស័ព្ទនេះ។ ទុកទទេ បើគ្មាន។"><input :id="id" v-model="form.discount" type="number" min="0" max="100" step="0.01" inputmode="decimal" class="field num"></FormField>
                <FormField v-slot="{ id }" label="កំណត់ចំណាំ" :error="errors.note"><input :id="id" v-model="form.note" class="field" maxlength="255"></FormField>
                <div class="flex gap-2">
                    <button class="btn btn-dark flex-1" :disabled="busy">រក្សាទុក</button>
                    <button v-if="form.id && may('customers_delete')" type="button" class="btn btn-bad" @click="dialog = 'delete'">លុប</button>
                </div>
            </form>
        </Modal>
        <Modal v-if="dialog === 'delete'" title="លុបអតិថិជននេះ?" @close="dialog = null">
            <p>«{{ form.name }}» នឹងត្រូវលុប។ វិក្កយបត្រចាស់ៗនៅដដែល ប៉ុន្តែលែងមានឈ្មោះអតិថិជន។</p>
            <div class="mt-5 flex justify-end gap-2"><button type="button" class="btn btn-line" @click="dialog = null">មិនលុប</button><button type="button" class="btn btn-bad" :disabled="busy" @click="remove">លុបអតិថិជន</button></div>
        </Modal>
    </div>
</template>
