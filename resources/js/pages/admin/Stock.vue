<script setup>
import { reactive } from 'vue';
import Pager from '../../components/Pager.vue';
import { dateTime, MOVEMENTS } from '../../format';
import { usePage } from '../../usePage';

const filters = reactive({ type: '' });
const { page, loading, load } = usePage('admin/stock-movements', filters);
</script>

<template>
    <div class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3 panel p-4">
            <select v-model="filters.type" class="field w-auto" aria-label="ប្រភេទចលនា"><option value="">ចលនាទាំងអស់</option><option v-for="(t, k) in MOVEMENTS" :key="k" :value="k">{{ t }}</option></select>
            <p class="text-[15px] text-soft">កែស្តុកនៅទំព័រ <RouterLink :to="{ name: 'products' }" class="link text-ink">ទំនិញ</RouterLink></p>
        </div>
        <p v-if="!page" class="py-16 text-center text-soft">{{ loading ? 'កំពុងផ្ទុក…' : 'មិនអាចផ្ទុកបានទេ' }}</p>
        <p v-else-if="!page.data.length" class="py-16 text-center text-soft">មិនទាន់មានចលនាស្តុកទេ</p>
        <div v-else class="card-grid" :class="loading && 'opacity-60'">
            <article v-for="m in page.data" :key="m.id" class="card flex flex-col p-3 sm:p-4">
                <p class="flex flex-wrap items-baseline justify-between gap-x-2"><b class="num text-2xl" :class="m.quantity > 0 ? 'text-good' : 'text-bad'">{{ m.quantity > 0 ? '+' : '' }}{{ m.quantity }}</b><span class="text-sm">{{ MOVEMENTS[m.type] }}</span></p>
                <p class="mt-1 line-clamp-2 text-[15px] leading-relaxed font-medium">{{ m.product.name }}</p>
                <p class="num text-sm text-soft">{{ m.product.sku }}</p>
                <div class="mt-auto pt-2 text-sm text-soft">
                    <p>ស្តុកនៅសល់ <b class="num text-ink">{{ m.stock_after }}</b></p>
                    <p v-if="m.note" class="line-clamp-2">{{ m.note }}</p>
                    <p v-if="m.user">{{ m.user.name }}</p>
                    <p class="num">{{ dateTime(m.created_at) }}</p>
                </div>
            </article>
        </div>
        <Pager :page="page" @go="load" />
    </div>
</template>
