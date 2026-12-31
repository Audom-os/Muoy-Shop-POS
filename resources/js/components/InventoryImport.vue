<script setup>
import { computed, ref } from 'vue';
import api from '../api';
import { usd } from '../format';
import { may, toast } from '../store';
import Icon from './Icon.vue';
import Modal from './Modal.vue';

/** An Excel file of products: first what would happen, then doing it. */
const emit = defineEmits(['close', 'done']);
const file = ref(null);
const found = ref(null);
const mode = ref('new');
const visible = ref(false);
const error = ref('');
const busy = ref(false);

const send = (url, more = {}) => {
    const form = new FormData();
    for (const [key, value] of Object.entries({ file: file.value, ...more })) form.append(key, value);
    return api.post(`admin/inventory/${url}`, form);
};

async function choose(event) {
    file.value = event.target.files[0] ?? null;
    event.target.value = ''; // the same file again, after it was corrected
    if (!file.value) return;
    [found.value, error.value, mode.value, busy.value] = [null, '', 'new', true];
    try {
        found.value = await send('preview');
    } catch (e) {
        error.value = e.message;
    } finally {
        busy.value = false;
    }
}

const WORDS = { price: 'តម្លៃលក់', sale_price: 'តម្លៃបញ្ចុះ', cost: 'ថ្លៃដើម', stock: 'ស្តុក', low_stock: 'ប្រាប់ពេលសល់', is_visible: 'ការបង្ហាញលើ Website', sku: 'Barcode' };
const details = (counts) => Object.entries(WORDS).filter(([key]) => counts[key]).map(([key, word]) => `${word} ${counts[key]}`).join(' · ');
const modes = computed(() => [
    { key: 'new', title: 'មិនប៉ះទំនិញចាស់', text: 'បន្ថែមតែទំនិញថ្មី' },
    { key: 'fill', title: 'បំពេញតែអ្វីដែលខ្វះ', text: details(found.value.fill), count: found.value.fill.products },
    { key: 'update', title: 'កែទំនិញចាស់តាមឯកសារ', text: details(found.value.update), count: found.value.update.products },
].filter((m) => m.key === 'new' || m.count));
const todo = computed(() => found.value.new + (modes.value.find((m) => m.key === mode.value)?.count ?? 0));

async function run() {
    busy.value = true;
    error.value = '';
    try {
        const { added, changed } = await send('import', { mode: mode.value, visible: visible.value ? 1 : 0 });
        toast([added && `បានបន្ថែម ${added} មុខ`, changed && `បានកែ ${changed} មុខ`].filter(Boolean).join(' · ') || 'គ្មានអ្វីត្រូវកែទេ');
        emit('done');
    } catch (e) {
        error.value = e.message;
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <Modal title="Import ទំនិញពី Excel" @close="emit('close')">
        <div class="space-y-4">
            <label class="flex min-h-16 cursor-pointer items-center justify-center gap-2 rounded-lg border border-dashed border-neutral-400 px-4 py-3 text-center text-[15px] hover:border-ink has-focus-visible:outline-2">
                <input type="file" accept=".xlsx,.csv" class="sr-only" :disabled="busy" @change="choose">
                <Icon name="upload" /><span class="wrap-anywhere">{{ file ? file.name : 'ជ្រើសឯកសារ Excel (.xlsx) ឬ CSV' }}</span>
            </label>
            <p v-if="!file" class="text-[15px] text-soft">ប្រើឯកសារពី «Export Excel» ឬឯកសារ inventory ពី Zobaze។ មិនទាន់មានអ្វីប្ដូរទេ រហូតដល់បងចុចបញ្ចូល។</p>
            <p v-if="busy && !found" class="text-center text-soft">កំពុងអានឯកសារ…</p>
            <p v-if="error" class="text-bad" role="alert">{{ error }}</p>

            <template v-if="found">
                <dl class="num grid grid-cols-3 divide-x divide-line rounded-lg border border-line text-center">
                    <div v-for="[label, value] in [['ថ្មី', found.new], ['មានរួចហើយ', found.known], ['ជួរខុស', found.problems_count]]" :key="label" class="py-3">
                        <dt class="text-sm text-soft">{{ label }}</dt><dd class="text-2xl font-bold" :class="label === 'ជួរខុស' && value && 'text-bad'">{{ value }}</dd>
                    </div>
                </dl>
                <details v-if="found.problems_count" class="rounded-lg border border-line px-4 py-2 text-[15px]" open>
                    <summary class="cursor-pointer py-1 font-medium">ជួរខុស មិនត្រូវបានបញ្ចូលទេ</summary>
                    <ul class="max-h-32 overflow-y-auto pb-1"><li v-for="p in found.problems" :key="p.row"><span class="num text-soft">ជួរទី {{ p.row }}៖</span> {{ p.text }}</li></ul>
                </details>
                <details v-if="found.new" class="rounded-lg border border-line px-4 py-2 text-[15px]">
                    <summary class="cursor-pointer py-1 font-medium">មើលទំនិញថ្មី</summary>
                    <ul class="max-h-48 overflow-y-auto pb-1"><li v-for="(p, i) in found.items" :key="i" class="flex justify-between gap-3 py-0.5"><span class="wrap-anywhere">{{ p.name }}</span><span class="num shrink-0 text-soft">{{ usd(p.price) }}<template v-if="may('stock')"> · {{ p.stock }}</template></span></li></ul>
                    <p v-if="found.new > found.items.length" class="text-soft">និង {{ found.new - found.items.length }} មុខទៀត</p>
                </details>
                <p v-if="found.categories.length" class="text-[15px]">ប្រភេទថ្មី៖ {{ found.categories.join(', ') }}</p>
                <fieldset v-if="modes.length > 1">
                    <legend class="label">ទំនិញដែលមានរួចហើយ</legend>
                    <label v-for="m in modes" :key="m.key" class="mt-2 flex cursor-pointer items-start gap-3 rounded-lg border px-3 py-2.5 text-[15px]" :class="mode === m.key ? 'border-ink' : 'border-line'">
                        <input v-model="mode" type="radio" :value="m.key" class="mt-1 size-4 accent-ink"><span><b class="font-medium">{{ m.title }}<template v-if="m.count"> ({{ m.count }} មុខ)</template></b><span class="num block text-sm text-soft">{{ m.text }}</span></span>
                    </label>
                </fieldset>
                <label v-if="found.new" class="flex min-h-11 cursor-pointer items-center gap-3 text-[15px]"><input v-model="visible" type="checkbox" class="size-5 shrink-0 accent-ink">បង្ហាញទំនិញថ្មីលើ Website ដែរ</label>
                <button type="button" class="btn btn-dark min-h-13 w-full text-lg" :disabled="busy || !todo" @click="run">{{ busy ? 'កំពុងបញ្ចូល…' : todo ? 'បញ្ចូល' : 'គ្មានអ្វីថ្មីត្រូវបញ្ចូលទេ' }}</button>
            </template>
        </div>
    </Modal>
</template>
