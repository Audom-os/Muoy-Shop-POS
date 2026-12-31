<script setup>
import { computed, ref } from 'vue';
import api from '../../api';
import Icon from '../../components/Icon.vue';
import ProductCard from '../../components/ProductCard.vue';
import { onLive } from '../../live';
import { vReveal } from '../../reveal';
import { shop } from '../../store';

const rows = ref({ featured: [], sale: [], latest: [] });
const state = ref('loading');

async function load(quiet = false) {
    if (!quiet) state.value = 'loading';
    try {
        const [featured, sale, latest] = await Promise.all([
            api.get('shop/products', { featured: true, per_page: 8 }),
            api.get('shop/products', { sale: true, per_page: 4 }),
            api.get('shop/products', { per_page: 8 }),
        ]);
        rows.value = { featured: featured.data, sale: sale.data, latest: latest.data };
        state.value = 'ready';
    } catch {
        if (!quiet) state.value = 'error';
    }
}
load();
onLive('shop', () => load(state.value === 'ready'));

const sections = computed(() => [
    { title: 'ទំនិញពេញនិយម', items: rows.value.featured, to: { name: 'shop' } },
    { title: 'កំពុងបញ្ចុះតម្លៃ', items: rows.value.sale, to: { name: 'shop', query: { sale: 1 } } },
    { title: 'ទំនិញមកថ្មី', items: rows.value.latest, to: { name: 'shop' } },
].filter((s) => s.items.length));
</script>

<template>
    <section class="mx-auto max-w-7xl px-4 pt-12 sm:px-6 lg:pt-16">
        <div class="grid items-end gap-6 lg:grid-cols-[1.4fr_1fr] lg:gap-12">
            <h1 class="rise text-[2rem] leading-[1.5] sm:text-5xl sm:leading-[1.45]">គ្រឿងតុបតែងខ្លួន<br>ដែលសាកសមនឹងអ្នក</h1>
            <div class="rise" style="--wait: .05s">
                <p class="max-w-md text-lg text-soft">ជ្រើសមើលទំនិញ និងតម្លៃនៅទីនេះ រួចផ្ញើសារមកហាងដើម្បីកុម្ម៉ង់។</p>
                <div class="mt-5 flex flex-wrap gap-3">
                    <RouterLink :to="{ name: 'shop' }" class="btn btn-dark">មើលទំនិញទាំងអស់</RouterLink>
                    <a v-if="shop.settings.telegram" :href="shop.settings.telegram" target="_blank" rel="noopener" class="btn btn-line"><Icon name="send" />ផ្ញើសារ Telegram</a>
                </div>
            </div>
        </div>
    </section>

    <div class="mx-auto max-w-7xl px-4 sm:px-6">
        <p v-if="state === 'loading'" class="py-20 text-center text-soft">កំពុងផ្ទុក…</p>
        <div v-else-if="state === 'error'" class="py-20 text-center">
            <p>មិនអាចផ្ទុកទំនិញបានទេ។</p>
            <button type="button" class="btn btn-dark mt-4" @click="load()">ព្យាយាមម្ដងទៀត</button>
        </div>
        <p v-else-if="!sections.length" class="py-20 text-center text-soft">ហាងកំពុងរៀបចំទំនិញ។ សូមត្រឡប់មកវិញឆាប់ៗ។</p>
        <section v-for="s in sections" :key="s.title" class="mt-16">
            <div v-reveal class="mb-5 flex items-baseline justify-between gap-4">
                <h2 class="text-2xl">{{ s.title }}</h2>
                <RouterLink :to="s.to" class="link shrink-0">មើលទាំងអស់</RouterLink>
            </div>
            <div class="grid grid-cols-2 gap-x-4 gap-y-8 md:grid-cols-4 md:gap-x-6">
                <ProductCard v-for="p in s.items" :key="p.id" :product="p" />
            </div>
        </section>
    </div>
</template>
