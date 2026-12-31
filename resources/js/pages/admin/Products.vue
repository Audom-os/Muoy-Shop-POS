<script setup>
import { reactive, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import api from '../../api';
import Icon from '../../components/Icon.vue';
import Pager from '../../components/Pager.vue';
import ProductImage from '../../components/ProductImage.vue';
import SearchBox from '../../components/SearchBox.vue';
import StockDialog from '../../components/StockDialog.vue';
import { usd } from '../../format';
import { PROMO } from '../../promo';
import { may, shop, toast, toastError } from '../../store';
import { usePage } from '../../usePage';

const route = useRoute();
const fromLink = () => ({ category: Number(route.query.category) || '', stock: route.query.stock ?? '', promo: false });
const filters = reactive({ search: '', ...fromLink(), per_page: 24 });
// The menu link opens this same page without filters.
watch(() => route.query, () => { if (route.name === 'products') Object.assign(filters, { search: '' }, fromLink()); });
const { page, loading, load, reload } = usePage('admin/products', filters);
const stocking = ref(null);

/** An item turned off stays in the list until the next look, so a wrong tap can be undone. */
const switching = ref(null);
async function switchPromo(product) {
    switching.value = product.id;
    try {
        const { buy2get1, group_id: group } = await api.put(`admin/products/${product.id}/promo`, { buy2get1: !product.buy2get1 });
        for (const p of page.value.data) if (p.id === product.id || (group && p.group_id === group)) p.buy2get1 = buy2get1;
        toast(buy2get1 ? `បានបើក «${PROMO}»` : `បានបិទ «${PROMO}»`);
    } catch (e) {
        toastError(e);
    } finally {
        switching.value = null;
    }
}

function stockSaved() {
    stocking.value = null;
    reload();
}
</script>

<template>
    <div class="space-y-4">
        <div class="panel grid grid-cols-2 gap-3 p-4 lg:grid-cols-[1fr_auto_auto_auto_auto]">
            <div class="max-lg:col-span-2"><SearchBox v-model="filters.search" placeholder="ឈ្មោះ ឬកូដទំនិញ" aria-label="ស្វែងរកទំនិញ" /></div>
            <select v-model="filters.category" class="field" aria-label="ប្រភេទ">
                <option value="">ប្រភេទទាំងអស់</option>
                <option v-for="c in shop.categories" :key="c.id" :value="c.id">{{ c.name }}</option>
            </select>
            <select v-model="filters.stock" class="field" aria-label="ស្តុក">
                <option value="">ស្តុកទាំងអស់</option><option value="low">ជិតអស់</option><option value="out">អស់ស្តុក</option>
            </select>
            <button type="button" class="btn max-lg:col-span-2" :class="filters.promo ? 'btn-dark' : 'btn-line'" :aria-pressed="filters.promo" @click="filters.promo = !filters.promo">មើលតែ {{ PROMO }}</button>
            <RouterLink v-if="may('products')" :to="{ name: 'product-new' }" class="btn btn-line border-ink max-lg:col-span-2"><Icon name="plus" />បន្ថែមទំនិញ</RouterLink>
        </div>

        <p v-if="!page" class="py-16 text-center text-soft">{{ loading ? 'កំពុងផ្ទុក…' : 'មិនអាចផ្ទុកបានទេ' }}</p>
        <div v-else-if="!page.data.length && filters.promo && !filters.search" class="space-y-3 py-16 text-center text-soft">
            <p>គ្មានទំនិញ «{{ PROMO }}» នៅទីនេះទេ។ ចុចប៊ូតុង «{{ PROMO }}» ក្រោមទំនិញណាមួយ ដើម្បីបើក។</p>
            <button type="button" class="btn btn-line" @click="filters.promo = false">បង្ហាញទំនិញទាំងអស់</button>
        </div>
        <p v-else-if="!page.data.length" class="py-16 text-center text-soft">រកមិនឃើញទំនិញទេ</p>
        <div v-else class="card-grid" :class="loading && 'opacity-60'">
            <article v-for="p in page.data" :key="p.id" class="card flex flex-col overflow-hidden">
                <component :is="may('products') ? 'RouterLink' : 'div'" v-bind="may('products') ? { to: { name: 'product-edit', params: { id: p.id } } } : {}" class="flex flex-1 flex-col" :class="may('products') && 'group'">
                    <span class="relative block">
                        <ProductImage :src="p.images?.[0]" :icon="p.category.icon" class="aspect-4/3! w-full" />
                        <span v-if="!p.is_visible" class="absolute top-2 left-2 rounded bg-ink px-2 py-0.5 text-sm text-white">លាក់ពី Website</span>
                        <span v-if="p.buy2get1" class="absolute bottom-2 left-2 rounded bg-bad px-2 py-0.5 text-sm text-white">{{ PROMO }}</span>
                    </span>
                    <span class="flex flex-1 flex-col px-3 pt-3">
                        <span class="line-clamp-2 text-[15px] leading-relaxed font-medium group-hover:underline group-hover:underline-offset-4">{{ p.name }}</span>
                        <span class="num text-sm text-soft">{{ p.sku }} · {{ p.category.name }}</span>
                        <span class="num mt-auto flex flex-wrap items-baseline gap-x-2 pt-2"><b class="text-lg">{{ usd(p.sale_price ?? p.price) }}</b><s v-if="p.sale_price != null" class="text-sm text-soft">{{ usd(p.price) }}</s></span>
                        <span class="num flex flex-wrap justify-between gap-x-2 text-sm"><span v-if="may('cost')" class="text-soft">ដើម {{ usd(p.cost) }}</span><span class="font-medium" :class="p.stock <= 0 ? 'text-bad' : p.stock <= p.low_stock ? 'text-warn' : ''">{{ p.stock <= 0 ? `អស់ស្តុក${p.stock < 0 ? ` (${p.stock})` : ''}` : p.stock <= p.low_stock ? `ជិតអស់ ${p.stock}` : `ស្តុក ${p.stock}` }}</span></span>
                    </span>
                </component>
                <div class="space-y-2 p-3">
                    <button v-if="may('products')" type="button" role="switch" class="flex min-h-11 w-full items-center justify-between gap-1 rounded-lg border px-3 text-left text-[15px] whitespace-nowrap disabled:opacity-60 max-sm:px-2 max-sm:text-[13px]" :class="p.buy2get1 ? 'border-bad bg-bad-bg font-medium text-bad' : 'border-line hover:border-ink'" :aria-checked="p.buy2get1" :aria-label="`${PROMO} ${p.name}`" :disabled="switching === p.id" @click="switchPromo(p)">
                        <span>{{ PROMO }}</span>
                        <span class="relative h-6 w-10 shrink-0 rounded-full transition-colors" :class="p.buy2get1 ? 'bg-bad' : 'bg-neutral-400'" aria-hidden="true"><span class="absolute top-0.5 left-0.5 size-5 rounded-full bg-white transition-transform" :class="p.buy2get1 && 'translate-x-4'" /></span>
                    </button>
                    <button v-if="may('stock')" type="button" class="btn btn-line w-full px-2" :aria-label="`កែស្តុក ${p.name}`" @click="stocking = p">កែស្តុក</button></div>
            </article>
        </div>
        <Pager :page="page" @go="load" />
        <StockDialog v-if="stocking" :product="stocking" @close="stocking = null" @saved="stockSaved" />
    </div>
</template>
