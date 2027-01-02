<script setup>
import { ref } from 'vue';
import api from '../../api';
import BarChart from '../../components/BarChart.vue';
import ProductImage from '../../components/ProductImage.vue';
import SaleCard from '../../components/SaleCard.vue';
import { khr, usd } from '../../format';
import { recall, remember } from '../../kept';
import { onLive } from '../../live';
import { may } from '../../store';

const data = ref(null);
const error = ref('');
const load = () => api.get('admin/dashboard').then((d) => {
    data.value = d;
    error.value = '';
    remember('dashboard', d);
});
// What it showed last time, until the server answers.
const known = recall('dashboard').then((d) => { data.value ??= d ?? null; });
load().catch(async (e) => {
    await known;
    if (!data.value) error.value = e.message;
});
onLive('admin', () => load().catch(() => {}));
</script>

<template>
    <p v-if="error" class="py-20 text-center text-bad">{{ error }}</p>
    <p v-else-if="!data" class="py-20 text-center text-soft">កំពុងផ្ទុក…</p>
    <div v-else class="space-y-5">
        <section class="panel grid grid-cols-2 gap-px overflow-hidden bg-line! *:bg-white *:p-4 sm:*:p-5" :class="may('cost') ? 'lg:grid-cols-[1.5fr_1fr_1fr_1fr]' : 'lg:grid-cols-[1.5fr_1fr_1fr]'" aria-label="សង្ខេប">
            <div :class="!may('cost') && 'max-lg:col-span-2'">
                <p class="text-soft">លក់បានថ្ងៃនេះ</p>
                <p class="text-2xl leading-normal lg:text-4xl font-bold">{{ usd(data.today.revenue) }}</p>
                <p class="num text-[15px] text-soft">{{ khr(data.today.revenue) }} <span class="whitespace-nowrap">· {{ data.today.orders }} វិក្កយបត្រ</span></p>
                <p v-if="data.today.expenses" class="num mt-1 text-[15px]">ចំណាយ {{ usd(-data.today.expenses) }} <span class="block">នៅសល់ <b :class="data.today.left < 0 && 'text-bad'">{{ usd(data.today.left) }}</b></span></p>
            </div>
            <div>
                <p class="text-soft">លក់បានម្សិលមិញ</p>
                <p class="text-2xl leading-normal font-bold">{{ usd(data.yesterday.revenue) }}</p>
                <p class="num text-[15px] text-soft">{{ data.yesterday.orders }} វិក្កយបត្រ</p>
            </div>
            <div v-if="may('cost')">
                <p class="text-soft">ចំណេញថ្ងៃនេះ</p>
                <p class="text-2xl leading-normal font-bold">{{ usd(data.today.profit) }}</p>
                <p class="text-[15px] text-soft">លក់ ដក ថ្លៃដើម</p>
            </div>
            <RouterLink :to="{ name: 'sales', query: { status: 'unpaid' } }" class="block hover:bg-mist!">
                <p class="text-soft">អតិថិជនជំពាក់</p>
                <p class="text-2xl leading-normal font-bold" :class="data.owed > 0 && 'text-warn'">{{ usd(data.owed) }}</p>
                <p class="num text-[15px] text-soft underline underline-offset-4">{{ data.owed_count }} វិក្កយបត្រ</p>
            </RouterLink>
        </section>

        <div class="grid grid-cols-1 gap-5 lg:grid-cols-[1.7fr_1fr]">
            <section class="panel p-5">
                <h2 class="mb-2 text-lg">ចំណូល 14 ថ្ងៃចុងក្រោយ</h2>
                <BarChart :days="data.daily" />
            </section>

            <section class="panel flex flex-col">
                <div class="flex items-baseline justify-between px-5 pt-5 pb-2">
                    <h2 class="text-lg">ទំនិញជិតអស់</h2>
                    <RouterLink v-if="data.low_stock_count && may('products', 'stock')" :to="{ name: 'products', query: { stock: 'low' } }" class="link num text-[15px]">ទាំងអស់ ({{ data.low_stock_count }})</RouterLink>
                </div>
                <p v-if="!data.low_stock.length" class="px-5 pb-5 text-soft">ស្តុកគ្រប់គ្រាន់ទាំងអស់។</p>
                <ul v-else class="pb-2">
                    <li v-for="p in data.low_stock" :key="p.id">
                        <component :is="may('products') ? 'RouterLink' : 'div'" v-bind="may('products') ? { to: { name: 'product-edit', params: { id: p.id } } } : {}" class="flex items-center gap-3 px-5 py-2 hover:bg-mist">
                            <ProductImage :src="p.images?.[0]" :icon="p.category.icon" class="size-10 shrink-0 rounded" />
                            <span class="min-w-0 flex-1 truncate text-[15px]">{{ p.name }}</span>
                            <span class="num shrink-0 text-[15px] font-medium" :class="p.stock > 0 ? 'text-warn' : 'text-bad'">{{ p.stock > 0 ? `សល់ ${p.stock}` : `អស់${p.stock < 0 ? ` (${p.stock})` : ''}` }}</span>
                        </component>
                    </li>
                </ul>
            </section>
        </div>

        <section class="panel">
            <div class="flex items-baseline justify-between px-5 pt-5 pb-1">
                <h2 class="text-lg">ការលក់ថ្មីៗ</h2>
                <RouterLink :to="{ name: 'sales' }" class="link text-[15px]">មើលទាំងអស់</RouterLink>
            </div>
            <p v-if="!data.recent.length" class="px-5 pb-5 text-soft">មិនទាន់មានការលក់ទេ។ ចុច «POS» ដើម្បីចាប់ផ្ដើម។</p>
            <div v-else class="card-grid p-3 sm:p-5 sm:pt-3">
                <SaleCard v-for="s in data.recent" :key="s.id" :sale="s" />
            </div>
        </section>
    </div>
</template>
