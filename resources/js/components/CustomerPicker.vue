<script setup>
import { computed, reactive, ref, watch } from 'vue';
import api from '../api';
import { findCustomers, openCatalogue, ready, refreshCatalogue } from '../catalogue';
import { usd } from '../format';
import FormField from './FormField.vue';
import Icon from './Icon.vue';
import LoadMore from './LoadMore.vue';
import Modal from './Modal.vue';
import SearchBox from './SearchBox.vue';

/** Choose who is buying: a known customer, a new one, or nobody in particular. */
defineProps({ selected: { type: Object, default: null } });
const emit = defineEmits(['close', 'pick']);

const filters = reactive({ search: '' });
const STEP = 30;
const shown = ref(STEP);
const loading = ref(!ready.value);
if (!ready.value) openCatalogue().finally(() => { loading.value = false; });
const found = computed(() => findCustomers(filters.search));
const page = computed(() => (ready.value ? { data: found.value.slice(0, shown.value), current_page: Math.ceil(shown.value / STEP), last_page: Math.ceil(found.value.length / STEP) } : null));
const more = () => { if (shown.value < found.value.length) shown.value += STEP; };
watch(filters, () => { shown.value = STEP; });
const adding = ref(false);
const form = reactive({ name: '', phone: '' });
const errors = ref({});
const failed = ref('');
const busy = ref(false);

/** What was searched for is most likely the new customer's name or number. */
function add() {
    const typed = filters.search.trim();
    const isPhone = /^[+\d\s-]+$/.test(typed);
    form.name = isPhone ? '' : typed;
    form.phone = isPhone ? typed : '';
    errors.value = {};
    failed.value = '';
    adding.value = true;
}

async function save() {
    busy.value = true;
    errors.value = {};
    failed.value = '';
    try {
        emit('pick', await api.post('admin/customers', { name: form.name.trim(), phone: form.phone.trim() || null }, { timeout: 15000 }));
        refreshCatalogue().catch(() => {});
    } catch (e) {
        // Without Internet the customer is added together with the sale.
        if (!e.status) emit('pick', { id: null, name: form.name.trim(), phone: form.phone.trim() || null, discount: 0 });
        errors.value = e.errors ?? {};
        failed.value = Object.keys(errors.value).length ? '' : e.message;
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <Modal :title="adding ? 'អតិថិជនថ្មី' : 'ជ្រើសរើសអតិថិជន'" @close="emit('close')">
        <form v-if="adding" class="space-y-4" @submit.prevent="save">
            <FormField v-slot="{ id }" label="ឈ្មោះ" :error="errors.name"><input :id="id" v-model="form.name" class="field" maxlength="150" required></FormField>
            <FormField v-slot="{ id }" label="លេខទូរស័ព្ទ" :error="errors.phone"><input :id="id" v-model="form.phone" type="tel" class="field" maxlength="30" placeholder="មិនចាំបាច់"></FormField>
            <p v-if="failed" class="rounded-lg bg-bad-bg px-3 py-2 text-[15px] text-bad" role="alert">{{ failed }}</p>
            <div class="flex gap-2">
                <button class="btn btn-dark flex-1" :disabled="busy">{{ busy ? 'កំពុងរក្សាទុក…' : 'រក្សាទុក និងជ្រើស' }}</button>
                <button type="button" class="btn btn-line" @click="adding = false">ថយក្រោយ</button>
            </div>
        </form>
        <div v-else>
            <div class="flex gap-2">
                <div class="min-w-0 flex-1"><SearchBox v-model="filters.search" placeholder="ឈ្មោះ ឬលេខទូរស័ព្ទ" aria-label="ស្វែងរកអតិថិជន" autofocus /></div>
                <button type="button" class="btn btn-line border-ink px-4" @click="add"><Icon name="plus" />ថ្មី</button>
            </div>
            <div class="mt-3 h-[min(24rem,50dvh)] overflow-y-auto rounded-lg border border-line">
                <button v-if="!filters.search" type="button" class="flex min-h-13 w-full items-center justify-between border-b border-line px-4 py-2 text-left hover:bg-mist" @click="emit('pick', null)"><span>អតិថិជនទូទៅ</span><Icon v-if="!selected" name="check" /></button>
                <p v-if="!page" class="py-10 text-center text-soft">{{ loading ? 'កំពុងផ្ទុក…' : 'មិនអាចផ្ទុកបានទេ' }}</p>
                <p v-else-if="!page.data.length" class="px-4 py-10 text-center text-soft">{{ filters.search ? 'រកមិនឃើញ។ ចុច «ថ្មី» ដើម្បីបន្ថែម' : 'មិនទាន់មានអតិថិជនទេ។ ចុច «ថ្មី» ដើម្បីបន្ថែម' }}</p>
                <template v-else>
                    <button v-for="c in page.data" :key="c.id" type="button" class="flex min-h-13 w-full items-center justify-between gap-3 border-b border-line px-4 py-2 text-left hover:bg-mist" @click="emit('pick', c)">
                        <span class="min-w-0"><span class="block font-medium wrap-break-word">{{ c.name }}</span><span v-if="c.phone" class="num block text-sm text-soft">{{ c.phone }}</span></span>
                        <span class="flex shrink-0 items-center gap-2"><span v-if="c.discount > 0" class="num rounded bg-good-bg px-2 py-0.5 text-sm font-medium text-good">បញ្ចុះតម្លៃ {{ c.discount }}%</span><span v-if="c.owed > 0" class="num text-sm font-medium text-warn">ជំពាក់ {{ usd(c.owed) }}</span><Icon v-if="selected && selected.id === c.id" name="check" /></span>
                    </button>
                    <LoadMore :page="page" :loading="loading" @more="more" />
                </template>
            </div>
        </div>
    </Modal>
</template>
