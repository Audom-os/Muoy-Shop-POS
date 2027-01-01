<script setup>
import { computed, ref } from 'vue';
import api from '../api';
import { toast, toastError } from '../store';
import Modal from './Modal.vue';
import SwitchMark from './SwitchMark.vue';

/** Puts whole categories on a promotion, one by one or all of them. Items on another promotion keep that one. */
const props = defineProps({ promotion: { type: Object, required: true } });
const emit = defineEmits(['close', 'changed']);
const list = ref(null);
const busy = ref(false);

const load = () => api.get(`admin/promotions/${props.promotion.id}/categories`).then((c) => { list.value = c; });
load().catch((e) => { toastError(e); emit('close'); });

const row = (c) => ({ ...c, room: c.total - c.elsewhere, full: c.on > 0 && c.on === c.total - c.elsewhere });
const rows = computed(() => list.value.map(row));
const sum = (key) => list.value.reduce((n, c) => n + c[key], 0);
const all = computed(() => row({ id: null, name: 'ប្រភេទទាំងអស់', total: sum('total'), on: sum('on'), elsewhere: sum('elsewhere') }));

async function toggle(c) {
    busy.value = true;
    try {
        const on = !c.full;
        const { changed } = await api.put(`admin/promotions/${props.promotion.id}/products`, { category_id: c.id, on });
        toast(on ? `បានដាក់ ${changed} មុខ` : `បានដក ${changed} មុខ`);
        emit('changed');
        await load();
    } catch (e) {
        toastError(e);
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <Modal :title="`ជ្រើសប្រភេទ — ${promotion.name}`" sheet @close="emit('close')">
        <p v-if="!list" class="py-8 text-center text-soft">កំពុងផ្ទុក…</p>
        <div v-else class="space-y-3">
            <ul class="max-h-[60dvh] space-y-2 overflow-y-auto">
                <li v-for="c in [all, ...rows]" :key="c.id ?? 'all'" :class="c.id === null && 'sticky top-0 bg-white pb-1'">
                    <button type="button" role="switch" :aria-checked="c.full" :disabled="busy || !c.room" class="flex min-h-14 w-full items-center gap-3 rounded-lg border px-4 py-2 text-left disabled:opacity-60" :class="[c.full ? 'border-bad' : c.id === null ? 'border-ink' : 'border-line', c.id === null && 'font-bold']" @click="toggle(c)">
                        <span class="min-w-0 flex-1">{{ c.name }}<span class="num block text-sm font-normal text-soft">{{ c.on ? `ដាក់ ${c.on} ក្នុង ${c.total} មុខ` : `${c.total} មុខ` }}<template v-if="c.elsewhere"> · {{ c.elsewhere }} នៅ Promotion ផ្សេង</template></span></span>
                        <SwitchMark :on="c.full" promo />
                    </button>
                </li>
            </ul>
            <p class="text-sm text-soft">ទំនិញដែលបន្ថែមក្រោយ មិនចូលដោយខ្លួនឯងទេ។ <RouterLink :to="{ name: 'products', query: { promotion: promotion.id } }" class="underline underline-offset-4">ជ្រើសម្ដងមួយមុខ</RouterLink></p>
            <button type="button" class="btn btn-dark w-full" @click="emit('close')">រួចរាល់</button>
        </div>
    </Modal>
</template>
