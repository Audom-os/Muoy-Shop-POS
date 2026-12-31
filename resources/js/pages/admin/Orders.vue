<script setup>
import { reactive, watch } from 'vue';
import { useRoute } from 'vue-router';
import Icon from '../../components/Icon.vue';
import Pager from '../../components/Pager.vue';
import SearchBox from '../../components/SearchBox.vue';
import StatusBadge from '../../components/StatusBadge.vue';
import { AREAS, dateTime, usd } from '../../format';
import { waiting } from '../../newOrders';
import { usePage } from '../../usePage';

const route = useRoute();
const STATUSES = { '': 'ចេញវិក្កយបត្រហើយ', new: 'មិនទាន់ចេញវិក្កយបត្រ', cancelled: 'បោះបង់' };
const asked = () => (route.query.status === 'new' ? 'new' : '');
const filters = reactive({ search: '', status: asked() });
watch(() => route.query.status, () => { filters.status = asked(); });
const { page, loading, load, reload } = usePage('admin/orders', filters);
// A new order appears without a refresh.
watch(waiting, reload);
</script>

<template>
    <div class="space-y-4">
        <div class="panel grid gap-3 p-4 sm:grid-cols-[1fr_auto]">
            <SearchBox v-model="filters.search" placeholder="លេខបញ្ជាទិញ ឈ្មោះ ឬលេខទូរស័ព្ទ" aria-label="ស្វែងរក" />
            <select v-model="filters.status" class="field" aria-label="ស្ថានភាព">
                <option v-for="(text, key) in STATUSES" :key="key" :value="key">{{ text }}</option>
            </select>
        </div>

        <button v-if="waiting && filters.status !== 'new'" type="button" class="btn btn-line num" @click="filters.status = 'new'"><Icon name="cart" />{{ waiting }} មិនទាន់ចេញវិក្កយបត្រ</button>

        <p v-if="!page" class="py-16 text-center text-soft">{{ loading ? 'កំពុងផ្ទុក…' : 'មិនអាចផ្ទុកបានទេ' }}</p>
        <p v-else-if="!page.data.length" class="py-16 text-center text-soft">{{ filters.search || filters.status ? 'រកមិនឃើញការបញ្ជាទិញទេ' : 'មិនទាន់មានការបញ្ជាទិញដែលចេញវិក្កយបត្រទេ' }}</p>
        <div v-else class="card-grid" :class="loading && 'opacity-60'">
            <RouterLink v-for="o in page.data" :key="o.id" :to="{ name: 'order', params: { id: o.order_no } }" class="card flex flex-col p-3 hover:border-ink sm:p-4">
                <span class="flex flex-wrap items-center justify-between gap-x-2 gap-y-1"><span class="num text-[15px] font-medium">{{ o.order_no }}</span><StatusBadge :status="o.status" /></span>
                <b class="num mt-2 text-xl sm:text-2xl" :class="o.status === 'cancelled' && 'text-soft line-through'">{{ usd(o.total) }}</b>
                <span class="mt-1 line-clamp-1 text-[15px]">{{ o.name }}</span>
                <span class="num text-[15px]">{{ o.phone }}</span>
                <span class="mt-auto pt-2 text-sm text-soft">
                    <span class="block">{{ AREAS[o.area] }} · ចំនួន {{ o.items_count }}</span>
                    <span class="num block">{{ dateTime(o.created_at) }}</span>
                </span>
            </RouterLink>
        </div>
        <Pager :page="page" @go="load" />
    </div>
</template>
