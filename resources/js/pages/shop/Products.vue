<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import api from '../../api';
import Pager from '../../components/Pager.vue';
import ProductCard from '../../components/ProductCard.vue';
import { onLive } from '../../live';
import { shop } from '../../store';

const route = useRoute();
const router = useRouter();
const page = ref(null);
const failed = ref(false);
let latest = 0;

const category = computed(() => shop.categories.find((c) => c.id === Number(route.query.category)));
const title = computed(() => {
    if (route.query.search) return `លទ្ធផលស្វែងរក «${route.query.search}»`;
    if (route.query.sale) return 'ទំនិញបញ្ចុះតម្លៃ';
    return category.value?.name ?? 'ទំនិញទាំងអស់';
});

// Filters live in the address bar, so a filtered list can be shared or reloaded.
const go = (changes) => {
    const query = { ...route.query, page: undefined, ...changes };
    router.push({ name: 'shop', query: Object.fromEntries(Object.entries(query).filter(([, v]) => v)) });
};

async function load(quiet = false) {
    const mine = ++latest;
    if (!quiet) failed.value = false;
    try {
        const { category: id, search, sort, sale, page: number } = route.query;
        const data = await api.get('shop/products', { category: id, search, sort, sale, page: number });
        if (mine === latest) page.value = data;
    } catch {
        if (mine === latest && !quiet) failed.value = true;
    }
}

watch(() => route.query, () => {
    if (route.name === 'shop') load();
}, { immediate: true });

onLive('shop', () => { if (route.name === 'shop' && page.value) load(true); });

function turn(number) {
    go({ page: number });
    window.scrollTo({ top: 0 });
}

const chip = (on) => ['shrink-0 rounded-lg border px-4 py-2 text-[15px] transition duration-200 active:scale-95', on ? 'border-ink bg-ink text-white' : 'border-line hover:border-ink'];
</script>

<template>
    <div class="mx-auto max-w-7xl px-4 pt-10 sm:px-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-3xl">{{ title }}</h1>
                <p v-if="page" class="num text-soft">{{ page.total }} មុខ</p>
            </div>
            <label class="flex items-center gap-2 text-[15px]">
                <span class="shrink-0 text-soft">តម្រៀបតាម</span>
                <select class="field w-auto" :value="route.query.sort ?? ''" @change="go({ sort: $event.target.value })">
                    <option value="">មកថ្មី</option>
                    <option value="price_asc">តម្លៃទាប → ខ្ពស់</option>
                    <option value="price_desc">តម្លៃខ្ពស់ → ទាប</option>
                </select>
            </label>
        </div>

        <div class="-mx-4 mt-5 flex gap-2 overflow-x-auto px-4 py-1 sm:mx-0 sm:flex-wrap sm:px-0">
            <button type="button" :class="chip(!route.query.category)" :aria-pressed="!route.query.category" @click="go({ category: undefined })">ទាំងអស់</button>
            <button v-for="c in shop.categories" :key="c.id" type="button" :class="chip(category?.id === c.id)" :aria-pressed="category?.id === c.id" @click="go({ category: c.id })">{{ c.name }}</button>
        </div>

        <div v-if="failed" class="py-24 text-center">
            <p>មិនអាចផ្ទុកទំនិញបានទេ។</p>
            <button type="button" class="btn btn-dark mt-4" @click="load()">ព្យាយាមម្ដងទៀត</button>
        </div>
        <p v-else-if="!page" class="py-24 text-center text-soft">កំពុងផ្ទុក…</p>
        <div v-else-if="!page.data.length" class="py-24 text-center">
            <p class="text-lg">រកមិនឃើញទំនិញដែលត្រូវគ្នាទេ</p>
            <RouterLink :to="{ name: 'shop' }" class="btn btn-dark mt-4">មើលទំនិញទាំងអស់</RouterLink>
        </div>
        <template v-else>
            <div class="mt-8 grid grid-cols-2 gap-x-4 gap-y-8 md:grid-cols-3 md:gap-x-6 lg:grid-cols-4">
                <ProductCard v-for="p in page.data" :key="p.id" :product="p" />
            </div>
            <Pager class="mt-8" :page="page" @go="turn" />
        </template>
    </div>
</template>
