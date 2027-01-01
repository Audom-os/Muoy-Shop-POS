<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import api from '../../api';
import Icon from '../../components/Icon.vue';
import InventoryImport from '../../components/InventoryImport.vue';
import Pager from '../../components/Pager.vue';
import Modal from '../../components/Modal.vue';
import ProductImage from '../../components/ProductImage.vue';
import PromoBadge from '../../components/PromoBadge.vue';
import SearchBox from '../../components/SearchBox.vue';
import StockDialog from '../../components/StockDialog.vue';
import { usd } from '../../format';
import { loadShop, may, shop, toast, toastError } from '../../store';
import { usePage } from '../../usePage';

const route = useRoute();
const fromLink = () => ({ category: Number(route.query.category) || '', stock: route.query.stock ?? '', promotion: '' });
const filters = reactive({ search: '', ...fromLink(), grouped: 1, per_page: 24 });
// The menu link opens this same page without filters.
watch(() => route.query, () => { if (route.name === 'products') Object.assign(filters, { search: '' }, fromLink()); });
const { page, loading, load, reload } = usePage('admin/products', filters);
const stocking = ref(null);

/** What a card says. It stands for every colour of its item: stock together, and the lowest price. */
function facts(p) {
    const all = p.colours?.length > 1 ? p.colours : [p];
    const many = all.length > 1;
    const [prices, costs] = ['selling_price', 'cost'].map((key) => all.map((c) => c[key] ?? 0));
    const range = (values) => [...new Set([Math.min(...values), Math.max(...values)])].map(usd).join(' – ');
    const out = all.filter((c) => c.stock <= 0).length;
    const low = all.filter((c) => c.stock <= c.low_stock).length;
    const stock = many ? all.reduce((sum, c) => sum + Math.max(0, c.stock), 0) : p.stock;
    const hidden = all.filter((c) => !c.is_visible).length;
    return {
        name: many ? p.title : p.name,
        colours: many ? all.length : 0,
        image: p.images?.[0] ?? all.find((c) => c.images?.length)?.images[0],
        price: Math.min(...prices),
        from: many && Math.min(...prices) < Math.max(...prices),
        cost: range(costs),
        hidden: hidden === all.length ? 'លាក់ពី Website' : hidden ? `លាក់ ${hidden} ពណ៌` : '',
        stock: out === all.length ? `អស់ស្តុក${stock < 0 ? ` (${stock})` : ''}` : `${low && !many ? 'ជិតអស់' : 'ស្តុក'} ${stock}`,
        some: many && out && out < all.length ? `អស់ ${out} ពណ៌` : '',
        tone: out === all.length ? 'text-bad' : low === all.length ? 'text-warn' : '',
    };
}
const cards = computed(() => (page.value?.data ?? []).map((p) => ({ p, f: facts(p) })));

const promotions = ref([]);
if (may('products')) api.get('admin/promotions').then((p) => { promotions.value = p; }).catch(toastError);
/** Opened from the promotion page: every item gets a switch for this one promotion. */
const choosing = computed(() => promotions.value.find((p) => p.id === Number(route.query.promotion)));

/** An item taken off stays in the list until the next look, so a wrong tap can be undone. */
const switching = ref(null);
async function promote(product, id) {
    switching.value = product.id;
    try {
        const { promotion_id, promotion, group_id: group } = await api.put(`admin/products/${product.id}/promotion`, { promotion_id: id });
        toast(promotion ? `បានដាក់ក្នុង «${promotion.name}»` : 'បានដក Promotion ចេញ');
        for (const p of page.value.data) if (p.id === product.id || (group && p.group_id === group)) Object.assign(p, { promotion_id, promotion });
        if (!filters.promotion) reload(); // the prices
    } catch (e) {
        toastError(e);
    } finally {
        switching.value = null;
    }
}

/** The chosen category, or the whole shop, at once. */
const asking = ref(null); // true: put on, false: take off
const place = computed(() => { const name = shop.categories.find((c) => c.id === filters.category)?.name; return name ? `ប្រភេទ «${name}»` : 'ហាង'; });
const changing = ref(false);
async function promoteAll() {
    changing.value = true;
    try {
        const { changed } = await api.put(`admin/promotions/${choosing.value.id}/products`, { category_id: filters.category || null, on: asking.value });
        toast(asking.value ? `បានដាក់ ${changed} មុខ` : `បានដក ${changed} មុខ`);
        asking.value = null;
        reload();
    } catch (e) {
        toastError(e);
    } finally {
        changing.value = false;
    }
}

/** All products as an Excel file, whatever the filters say. */
const exporting = ref(false);
async function exportAll() {
    exporting.value = true;
    try {
        await api.download('admin/inventory/export', {});
    } catch (e) {
        toastError(e);
    } finally {
        exporting.value = false;
    }
}

const importing = ref(false);
function imported() {
    importing.value = false;
    loadShop().catch(() => {}); // the file can bring categories
    load();
}

function stockSaved() {
    stocking.value = null;
    reload();
}
</script>

<template>
    <div class="space-y-4">
        <div v-if="choosing" class="panel flex flex-wrap items-center gap-3 border-bad! p-4">
            <p class="mr-auto">ជ្រើសទំនិញសម្រាប់ <b class="text-bad">{{ choosing.name }}</b></p>
            <button type="button" class="btn btn-line" @click="asking = true">ដាក់ទាំង{{ place }}</button>
            <button type="button" class="btn btn-line" @click="asking = false">ដកចេញទាំង{{ place }}</button>
            <RouterLink :to="{ name: 'promotions' }" class="btn btn-dark"><Icon name="check" />រួចរាល់</RouterLink>
        </div>
        <div class="panel grid grid-cols-2 gap-3 p-4 lg:grid-cols-[1fr_auto_auto_auto_auto]">
            <div class="max-lg:col-span-2"><SearchBox v-model="filters.search" placeholder="ឈ្មោះ ឬកូដទំនិញ" aria-label="ស្វែងរកទំនិញ" /></div>
            <select v-model="filters.category" class="field" aria-label="ប្រភេទ">
                <option value="">ប្រភេទទាំងអស់</option>
                <option v-for="c in shop.categories" :key="c.id" :value="c.id">{{ c.name }}</option>
            </select>
            <select v-model="filters.stock" class="field" aria-label="ស្តុក">
                <option value="">ស្តុកទាំងអស់</option><option value="low">ជិតអស់</option><option value="out">អស់ស្តុក</option>
            </select>
            <select v-if="promotions.length" v-model="filters.promotion" class="field lg:w-44" aria-label="Promotion">
                <option value="">Promotion ទាំងអស់</option><option v-for="p in promotions" :key="p.id" :value="p.id">មើលតែ {{ p.name }}</option>
            </select>
            <RouterLink v-if="may('products')" :to="{ name: 'product-new' }" class="btn btn-line border-ink px-3" :class="!promotions.length && 'max-lg:col-span-2'"><Icon name="plus" />បន្ថែមទំនិញ</RouterLink>
        </div>
        <div v-if="may('products') && !choosing" class="grid grid-cols-2 gap-3 sm:flex sm:justify-end">
            <button type="button" class="btn btn-line" :disabled="exporting" @click="exportAll"><Icon name="download" />{{ exporting ? 'កំពុងរៀបចំ…' : 'Export Excel' }}</button>
            <button type="button" class="btn btn-line" @click="importing = true"><Icon name="upload" />Import Excel</button>
        </div>

        <p v-if="!page" class="py-16 text-center text-soft">{{ loading ? 'កំពុងផ្ទុក…' : 'មិនអាចផ្ទុកបានទេ' }}</p>
        <p v-else-if="!page.data.length" class="py-16 text-center text-soft">រកមិនឃើញទំនិញទេ</p>
        <div v-else class="card-grid" :class="loading && 'opacity-60'">
            <article v-for="{ p, f } in cards" :key="p.id" class="card flex flex-col overflow-hidden">
                <component :is="may('products') ? 'RouterLink' : 'div'" v-bind="may('products') ? { to: { name: 'product-edit', params: { id: p.id } } } : {}" class="flex flex-1 flex-col" :class="may('products') && 'group'">
                    <span class="relative block">
                        <ProductImage :src="f.image" :icon="p.category.icon" class="aspect-4/3! w-full" />
                        <span v-if="f.hidden" class="absolute top-2 left-2 rounded bg-ink px-2 py-0.5 text-sm text-white">{{ f.hidden }}</span>
                        <PromoBadge v-if="p.promotion?.is_active" :promo="p.promotion" class="absolute bottom-2 left-2" />
                    </span>
                    <span class="flex flex-1 flex-col px-3 pt-3">
                        <span class="line-clamp-2 text-[15px] leading-relaxed font-medium group-hover:underline group-hover:underline-offset-4">{{ f.name }}</span>
                        <span class="num text-sm text-soft">{{ p.sku }} · {{ p.category.name }}</span>
                        <span v-if="f.colours" class="num text-sm font-medium">{{ f.colours }} ពណ៌ / ម៉ូដ</span>
                        <span class="num mt-auto flex flex-wrap items-baseline gap-x-2 pt-2"><span v-if="f.from" class="-mr-1 text-sm text-soft">ចាប់ពី</span><b class="text-lg">{{ usd(f.price) }}</b><s v-if="!f.from && p.selling_price < p.price" class="text-sm text-soft">{{ usd(p.price) }}</s></span>
                        <span class="num flex flex-wrap justify-between gap-x-2 text-sm"><span v-if="may('cost')" class="text-soft">ដើម {{ f.cost }}</span><span class="font-medium" :class="f.tone">{{ f.stock }}<span v-if="f.some" class="text-bad"> · {{ f.some }}</span></span></span>
                    </span>
                </component>
                <div class="space-y-2 p-3">
                    <button v-if="choosing" type="button" role="switch" class="flex min-h-11 w-full items-center justify-between gap-2 rounded-lg border px-3 text-left text-[15px] disabled:opacity-60 max-sm:px-2" :class="p.promotion_id === choosing.id ? 'border-bad bg-bad-bg font-medium text-bad' : 'border-line hover:border-ink'" :aria-checked="p.promotion_id === choosing.id" :aria-label="`${choosing.name} ${p.name}`" :disabled="switching === p.id" @click="promote(p, p.promotion_id === choosing.id ? null : choosing.id)">
                        <span class="truncate">{{ p.promotion_id === choosing.id ? 'បានដាក់' : p.promotion ? 'ប្ដូរមកនេះ' : 'ដាក់ចូល' }}</span>
                        <span class="relative h-6 w-10 shrink-0 rounded-full transition-colors" :class="p.promotion_id === choosing.id ? 'bg-bad' : 'bg-neutral-400'" aria-hidden="true"><span class="absolute top-0.5 left-0.5 size-5 rounded-full bg-white transition-transform" :class="p.promotion_id === choosing.id && 'translate-x-4'" /></span>
                    </button>
                    <select v-else-if="promotions.length" class="field text-[15px]" :class="p.promotion_id && 'border-bad! font-medium text-bad'" :value="p.promotion_id ?? ''" :disabled="switching === p.id" :aria-label="`Promotion ${p.name}`" @change="promote(p, Number($event.target.value) || null)">
                        <option value="">គ្មាន Promotion</option><option v-for="o in promotions" :key="o.id" :value="o.id">{{ o.name }}{{ o.is_active ? '' : ' (បានបិទ)' }}</option>
                    </select>
                    <button v-if="may('stock')" type="button" class="btn btn-line w-full px-2" :aria-label="`កែស្តុក ${f.name}`" @click="stocking = p">កែស្តុក</button></div>
            </article>
        </div>
        <Pager :page="page" @go="load" />
        <Modal v-if="asking !== null" :title="asking ? 'ដាក់ទំនិញច្រើនម្ដង?' : 'ដកទំនិញច្រើនម្ដង?'" @close="asking = null">
            <p>{{ asking ? `ទំនិញទាំងអស់ក្នុង${place} នឹងចូល «${choosing.name}»។ ទំនិញដែលមាន Promotion ផ្សេងរួចហើយ នៅដដែល។` : `ទំនិញទាំងអស់ក្នុង${place} នឹងចេញពី «${choosing.name}»។` }}</p>
            <div class="mt-5 flex justify-end gap-2"><button type="button" class="btn btn-line" @click="asking = null">បោះបង់</button><button type="button" class="btn btn-dark" :disabled="changing" @click="promoteAll">{{ asking ? 'ដាក់ចូល' : 'ដកចេញ' }}</button></div>
        </Modal>
        <InventoryImport v-if="importing" @close="importing = false" @done="imported" />
        <StockDialog v-if="stocking" :product="stocking" @close="stocking = null" @saved="stockSaved" />
    </div>
</template>
