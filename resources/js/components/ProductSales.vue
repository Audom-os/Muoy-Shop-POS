<script setup>
import { ref } from 'vue';
import api from '../api';
import { dateTime, usd } from '../format';
import Modal from './Modal.vue';
import StatusBadge from './StatusBadge.vue';

/** The invoices on which one item was sold in these days. */
const props = defineProps({ name: { type: String, required: true }, from: { type: String, required: true }, to: { type: String, required: true } });
defineEmits(['close']);
const data = ref(null);
const error = ref('');
api.get('admin/reports/product', { ...props }).then((d) => { data.value = d; }).catch((e) => { error.value = e.message; });
</script>

<template>
    <Modal :title="name" @close="$emit('close')">
        <p v-if="error" class="py-8 text-center text-bad">{{ error }}</p>
        <p v-else-if="!data" class="py-8 text-center text-soft">កំពុងផ្ទុក…</p>
        <p v-else-if="!data.sales.length" class="py-8 text-center text-soft">គ្មានការលក់ក្នុងរយៈពេលនេះទេ</p>
        <template v-else>
            <p class="num mb-3 text-[15px] text-soft">លក់បាន <b class="text-ink">{{ data.qty }}</b> · {{ usd(data.revenue) }} · {{ data.sales.length }} វិក្កយបត្រ</p>
            <ul class="-mx-5 divide-y divide-line border-t border-line">
                <li v-for="s in data.sales" :key="s.id">
                    <RouterLink :to="{ name: 'sale', params: { id: s.id } }" class="flex items-center gap-4 px-5 py-3 hover:bg-mist">
                        <span class="min-w-0 flex-1">
                            <span class="flex flex-wrap items-center gap-x-2"><span class="num font-medium underline decoration-neutral-400 underline-offset-4">{{ s.invoice_no }}</span><StatusBadge v-if="s.status !== 'paid'" :status="s.status" /></span>
                            <span class="num block text-sm text-soft">{{ dateTime(s.sold_at) }}</span>
                            <span v-if="s.customer" class="block truncate text-sm text-soft">{{ s.customer.name }}</span>
                        </span>
                        <span class="num shrink-0 text-right"><b class="block">{{ usd(s.revenue) }}</b><span class="block text-sm text-soft">ចំនួន {{ s.qty }}</span></span>
                    </RouterLink>
                </li>
            </ul>
        </template>
    </Modal>
</template>
