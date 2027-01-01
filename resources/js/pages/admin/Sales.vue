<script setup>
import { reactive } from 'vue';
import { useRoute } from 'vue-router';
import Pager from '../../components/Pager.vue';
import SaleCard from '../../components/SaleCard.vue';
import SearchBox from '../../components/SearchBox.vue';
import { STATUSES } from '../../format';
import { usePage } from '../../usePage';

const route = useRoute();
const filters = reactive({ search: '', status: route.query.status ?? '', customer: route.query.customer ?? '', from: '', to: '' });
const { page, loading, load } = usePage('admin/sales', filters);
</script>

<template>
    <div class="space-y-4">
        <div class="panel grid grid-cols-2 gap-3 p-4 lg:grid-cols-[1fr_auto_auto_auto]">
            <div class="max-lg:col-span-2"><SearchBox v-model="filters.search" placeholder="លេខវិក្កយបត្រ ឈ្មោះ ឬលេខទូរស័ព្ទ" aria-label="ស្វែងរក" /></div>
            <select v-model="filters.status" class="field max-lg:col-span-2" aria-label="ស្ថានភាព">
                <option value="">ស្ថានភាពទាំងអស់</option>
                <option v-for="(text, key) in STATUSES" :key="key" :value="key">{{ text }}</option>
            </select>
            <label class="flex gap-x-2 text-[15px] text-soft max-sm:flex-col sm:items-center"><span class="shrink-0">ពីថ្ងៃ</span><input v-model="filters.from" type="date" class="field"></label>
            <label class="flex gap-x-2 text-[15px] text-soft max-sm:flex-col sm:items-center"><span class="shrink-0">ដល់ថ្ងៃ</span><input v-model="filters.to" type="date" class="field"></label>
        </div>
        <p v-if="filters.customer" class="text-[15px]">បង្ហាញតែអតិថិជនម្នាក់ · <button type="button" class="link" @click="filters.customer = ''">បង្ហាញទាំងអស់</button></p>

        <p v-if="!page" class="py-16 text-center text-soft">{{ loading ? 'កំពុងផ្ទុក…' : 'មិនអាចផ្ទុកបានទេ' }}</p>
        <p v-else-if="!page.data.length" class="py-16 text-center text-soft">រកមិនឃើញការលក់ទេ</p>
        <div v-else class="card-grid" :class="loading && 'opacity-60'">
            <SaleCard v-for="s in page.data" :key="s.id" :sale="s" />
        </div>
        <Pager :page="page" @go="load" />
    </div>
</template>
