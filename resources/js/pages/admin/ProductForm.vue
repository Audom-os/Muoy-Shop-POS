<script setup>
import { computed, reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import api from '../../api';
import FormField from '../../components/FormField.vue';
import Icon from '../../components/Icon.vue';
import Modal from '../../components/Modal.vue';
import PhotoPicker from '../../components/PhotoPicker.vue';
import ProductImage from '../../components/ProductImage.vue';
import StockDialog from '../../components/StockDialog.vue';
import { usd } from '../../format';
import { loadShop, may, shop, toast, toastError } from '../../store';

const MAX_IMAGES = 6;
const route = useRoute();
const router = useRouter();
const id = route.params.id;
const colourOf = id ? null : route.query.colour_of; // the new product is one more colour of this one
const form = reactive({ name: '', variant: '', category_id: '', sku: '', description: '', cost: '', price: '', sale_price: '', stock: 0, low_stock: 3, images: [], is_visible: true, is_featured: false, promotion_id: null });
const errors = ref({});
const ready = ref(!id && !colourOf);
const colours = ref([]);
// More colours, saved together with this new product.
const more = reactive([]);
let made = 0;
const addColour = () => more.push({ key: ++made, variant: '', sku: '', cost: '', price: '', sale_price: '', stock: 0, images: [] });
const busy = ref(false);
const uploading = ref(0);
const dialog = ref(null); // 'stock' | 'delete'

if (id) {
    api.get(`admin/products/${id}`).then((p) => {
        for (const key of Object.keys(form)) form[key] = p[key] ?? (key === 'images' ? [] : '');
        form.name = p.title;
        form.promotion_id = p.promotion_id;
        colours.value = p.colours;
        ready.value = true;
    }).catch(toastError);
} else if (colourOf) {
    // Same item, so only the colour, photos, code and stock are left to fill in.
    api.get(`admin/products/${colourOf}`).then((p) => {
        for (const key of ['category_id', 'description', 'cost', 'price', 'sale_price', 'low_stock']) form[key] = p[key] ?? '';
        form.promotion_id = p.promotion_id;
        form.name = p.title;
        colours.value = p.colours;
        ready.value = true;
    }).catch(toastError);
}

const promotions = ref([]);
api.get('admin/promotions').then((p) => { promotions.value = p; }).catch(toastError);

const profit = computed(() => {
    const usual = form.sale_price !== '' && form.sale_price !== null ? form.sale_price : form.price;
    const promotion = promotions.value.find((p) => p.id === form.promotion_id && p.is_active);
    const price = promotion?.percent_off && usual !== '' ? Math.min(usual, form.price * (1 - promotion.percent_off / 100)) : usual;
    return !may('cost') || price === '' || form.cost === '' ? null : Number(price) - Number(form.cost);
});

const blank = (value) => (value === '' ? null : value);
const same = (value) => (value === '' || value === null ? '' : String(value)); // shown where a colour has no price of its own

async function save() {
    busy.value = true;
    errors.value = {};
    const data = { ...form, sku: form.sku || null, sale_price: form.sale_price === '' ? null : form.sale_price };
    try {
        if (id) await api.put(`admin/products/${id}`, data);
        else await api.post('admin/products', { ...data, colour_of: colourOf || null, colours: more.map(({ key, ...colour }) => ({ ...colour, sku: colour.sku || null, cost: blank(colour.cost), price: blank(colour.price), sale_price: blank(colour.sale_price) })) });
        toast(more.length ? `បានរក្សាទុក ${more.length + 1} ពណ៌` : 'បានរក្សាទុកទំនិញ');
        router.push({ name: 'products' });
        loadShop().catch(() => {});
    } catch (e) {
        errors.value = e.errors ?? {};
        toastError(e);
    } finally {
        busy.value = false;
    }
}

async function remove() {
    busy.value = true;
    try {
        await api.delete(`admin/products/${id}`);
        toast('បានលុបទំនិញ');
        router.push({ name: 'products' });
        loadShop().catch(() => {});
    } catch (e) {
        toastError(e);
    } finally {
        busy.value = false;
    }
}

function stockSaved(product) {
    form.stock = product.stock;
    dialog.value = null;
}
</script>

<template>
    <p v-if="!ready" class="py-20 text-center text-soft">កំពុងផ្ទុក…</p>
    <form v-else class="grid items-start gap-5 lg:grid-cols-[1.6fr_1fr]" @submit.prevent="save">
        <div class="space-y-5">
            <section class="panel space-y-4 p-5">
                <FormField v-slot="{ id: f }" label="ឈ្មោះទំនិញ" :error="errors.name"><input :id="f" v-model="form.name" class="field" maxlength="150" required></FormField>
                <FormField v-slot="{ id: f }" label="ពណ៌ / ម៉ូដ" :error="errors.variant" hint="ឧ. ពណ៌ខ្មៅ។ ទុកទទេ បើទំនិញគ្មានពណ៌ឲ្យជ្រើស"><input :id="f" v-model="form.variant" class="field" maxlength="100" :required="!!colourOf || more.length > 0"></FormField>
                <div class="grid grid-cols-2 gap-4">
                    <FormField v-slot="{ id: f }" label="ប្រភេទ" :error="errors.category_id">
                        <select :id="f" v-model="form.category_id" class="field" required><option value="" disabled>ជ្រើសប្រភេទ</option><option v-for="c in shop.categories" :key="c.id" :value="c.id">{{ c.name }}</option></select>
                    </FormField>
                    <FormField v-slot="{ id: f }" label="កូដទំនិញ / Barcode" :error="errors.sku" hint="ស្កេន barcode ឬទុកទទេ ប្រព័ន្ធបង្កើតឲ្យ"><input :id="f" v-model="form.sku" class="field" maxlength="50" @keydown.enter.prevent></FormField>
                </div>
                <FormField v-slot="{ id: f }" label="ការពិពណ៌នា" :error="errors.description"><textarea :id="f" v-model="form.description" rows="5" class="field" placeholder="ទំហំ ពណ៌ សម្ភារៈ ការធានា…" /></FormField>
            </section>

            <section v-if="colours.length" class="panel p-5">
                <h2 class="text-lg">ពណ៌ / ម៉ូដរបស់ទំនិញនេះ</h2>
                <p class="mb-3 text-[15px] text-soft">លើ Website បង្ហាញជាទំនិញតែ 1 ហើយអតិថិជនជ្រើសពណ៌ពេលចុចមើល។ ពណ៌នីមួយៗមានស្តុក និងតម្លៃរៀងខ្លួន។</p>
                <div class="grid grid-cols-3 gap-3 sm:grid-cols-5">
                    <component :is="String(c.id) === id ? 'div' : 'RouterLink'" v-for="c in colours" :key="c.id" v-bind="String(c.id) === id ? {} : { to: { name: 'product-edit', params: { id: c.id } } }" class="block text-center text-sm" :aria-current="String(c.id) === id ? 'true' : undefined">
                        <ProductImage :src="c.images?.[0]" class="rounded-lg border-2" :class="String(c.id) === id ? 'border-ink' : 'border-line hover:border-neutral-500'" />
                        <span class="mt-1 line-clamp-2 leading-normal">{{ c.variant || c.sku }}</span>
                        <span class="num text-soft">ស្តុក {{ c.stock }}</span>
                    </component>
                    <RouterLink v-if="id" :to="{ name: 'product-new', query: { colour_of: id } }" class="flex aspect-square flex-col items-center justify-center gap-1 rounded-lg border border-dashed border-neutral-400 text-center text-[15px] text-soft hover:border-ink hover:text-ink"><Icon name="plus" />បន្ថែមពណ៌</RouterLink>
                </div>
            </section>

            <section class="panel p-5">
                <h2 class="text-lg">រូបភាព</h2>
                <p class="mb-3 text-[15px] text-soft">រូបទី 1 ជារូបមេ។ ដាក់បានច្រើនបំផុត {{ MAX_IMAGES }} រូប។</p>
                <PhotoPicker :images="form.images" :max="MAX_IMAGES" @uploading="(n) => { uploading += n; }" />
            </section>

            <section v-if="!id" class="panel p-5">
                <h2 class="text-lg">ពណ៌ផ្សេងទៀតនៃទំនិញនេះ</h2>
                <p class="mb-3 text-[15px] text-soft">ទំនិញដដែល តែខុសពណ៌។ ឈ្មោះ ប្រភេទ និងការពិពណ៌នា យកតាមខាងលើ។ ពណ៌នីមួយៗមានតម្លៃ ស្តុក និងរូបរៀងខ្លួន។ ទុកតម្លៃទទេ បើតម្លៃដូចពណ៌ទី 1។</p>
                <div v-for="(c, i) in more" :key="c.key" class="mb-4 space-y-4 rounded-lg border border-line p-4">
                    <div class="flex items-center justify-between"><h3 class="text-base">ពណ៌ទី {{ i + 2 }}</h3><button type="button" class="icon-btn hover:text-bad" :disabled="uploading > 0" :aria-label="`ដកពណ៌ទី ${i + 2} ចេញ`" @click="more.splice(i, 1)"><Icon name="trash" /></button></div>
                    <FormField v-slot="{ id: f }" label="ពណ៌ / ម៉ូដ" :error="errors[`colours.${i}.variant`]"><input :id="f" v-model="c.variant" class="field" maxlength="100" placeholder="ឧ. ពណ៌ស" required></FormField>
                    <div class="grid grid-cols-2 gap-4" :class="may('cost') && 'sm:grid-cols-3'">
                        <FormField v-if="may('cost')" v-slot="{ id: f }" label="ថ្លៃដើម ($)" :error="errors[`colours.${i}.cost`]"><input :id="f" v-model="c.cost" type="number" min="0" step="0.01" class="field num" :placeholder="same(form.cost)"></FormField>
                        <FormField v-slot="{ id: f }" label="តម្លៃលក់ ($)" :error="errors[`colours.${i}.price`]"><input :id="f" v-model="c.price" type="number" min="0" step="0.01" class="field num" :placeholder="same(form.price)"></FormField>
                        <FormField v-slot="{ id: f }" label="តម្លៃបញ្ចុះ ($)" :error="errors[`colours.${i}.sale_price`]"><input :id="f" v-model="c.sale_price" type="number" min="0" step="0.01" class="field num" :placeholder="c.price === '' ? same(form.sale_price) : ''"></FormField>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <FormField v-if="may('stock')" v-slot="{ id: f }" label="ចំនួនដំបូង" :error="errors[`colours.${i}.stock`]"><input :id="f" v-model="c.stock" type="number" min="0" step="1" class="field num"></FormField>
                        <FormField v-slot="{ id: f }" label="កូដទំនិញ / Barcode" :error="errors[`colours.${i}.sku`]"><input :id="f" v-model="c.sku" class="field" maxlength="50" placeholder="ទុកទទេក៏បាន" @keydown.enter.prevent></FormField>
                    </div>
                    <PhotoPicker :images="c.images" :max="MAX_IMAGES" @uploading="(n) => { uploading += n; }" />
                </div>
                <button v-if="more.length < 20" type="button" class="btn btn-line w-full border-ink" @click="addColour"><Icon name="plus" />បន្ថែមពណ៌</button>
            </section>
        </div>

        <div class="space-y-5">
            <section class="panel space-y-4 p-5">
                <h2 class="text-lg">តម្លៃ ($)</h2>
                <div class="grid grid-cols-2 gap-4">
                    <FormField v-if="may('cost')" v-slot="{ id: f }" label="ថ្លៃដើម" :error="errors.cost"><input :id="f" v-model="form.cost" type="number" min="0" step="0.01" class="field num" required></FormField>
                    <FormField v-slot="{ id: f }" label="តម្លៃលក់" :error="errors.price"><input :id="f" v-model="form.price" type="number" min="0" step="0.01" class="field num" required></FormField>
                </div>
                <FormField v-slot="{ id: f }" label="តម្លៃបញ្ចុះ" :error="errors.sale_price" hint="ទុកទទេ ប្រសិនបើមិនបញ្ចុះតម្លៃ"><input :id="f" v-model="form.sale_price" type="number" min="0" step="0.01" class="field num"></FormField>
                <p v-if="profit !== null" class="num rounded-lg px-3 py-2 text-[15px]" :class="profit < 0 ? 'bg-bad-bg text-bad' : 'bg-mist'">{{ profit < 0 ? 'ខាត' : 'ចំណេញ' }} {{ usd(Math.abs(profit)) }} ក្នុងមួយ</p>
            </section>

            <section class="panel space-y-3 p-5">
                <h2 class="text-lg">Promotion</h2>
                <select v-model="form.promotion_id" class="field" aria-label="Promotion"><option :value="null">គ្មាន Promotion</option><option v-for="p in promotions" :key="p.id" :value="p.id">{{ p.name }}{{ p.is_active ? '' : ' (បានបិទ)' }}</option></select>
                <p class="text-sm text-soft">ប្រើសម្រាប់គ្រប់ពណ៌របស់ទំនិញនេះ។ <RouterLink :to="{ name: 'promotions' }" class="underline underline-offset-4">បង្កើត Promotion ថ្មី</RouterLink></p>
            </section>

            <section class="panel space-y-4 p-5">
                <h2 class="text-lg">ស្តុក</h2>
                <FormField v-if="!id && may('stock')" v-slot="{ id: f }" label="ចំនួនដំបូង" :error="errors.stock"><input :id="f" v-model="form.stock" type="number" min="0" step="1" class="field num"></FormField>
                <div v-else-if="id" class="flex items-center justify-between"><span>មានក្នុងស្តុក <b class="num text-xl">{{ form.stock }}</b></span><button v-if="may('stock')" type="button" class="btn btn-line" @click="dialog = 'stock'">កែស្តុក</button></div>
                <RouterLink v-if="id" :to="{ name: 'labels', query: { add: id } }" class="btn btn-line w-full"><Icon name="print" />បោះពុម្ពស្លាក Barcode</RouterLink>
                <FormField v-slot="{ id: f }" label="ជូនដំណឹងពេលសល់ត្រឹម" :error="errors.low_stock"><input :id="f" v-model="form.low_stock" type="number" min="0" step="1" class="field num" required></FormField>
            </section>

            <section class="panel space-y-3 p-5">
                <h2 class="text-lg">លើ Website</h2>
                <label class="flex items-center gap-3"><input v-model="form.is_visible" type="checkbox" class="size-5 accent-ink">បង្ហាញឲ្យអតិថិជនឃើញ</label>
                <label class="flex items-center gap-3"><input v-model="form.is_featured" type="checkbox" class="size-5 accent-ink">ដាក់ក្នុង «ទំនិញពេញនិយម»</label>
            </section>

            <div class="flex gap-2">
                <button class="btn btn-dark flex-1" :disabled="busy || uploading > 0">{{ busy ? 'កំពុងរក្សាទុក…' : 'រក្សាទុក' }}</button>
                <RouterLink :to="{ name: 'products' }" class="btn btn-line">ថយក្រោយ</RouterLink>
                <button v-if="id" type="button" class="btn btn-bad px-3" aria-label="លុបទំនិញ" @click="dialog = 'delete'"><Icon name="trash" /></button>
            </div>
        </div>
    </form>
    <StockDialog v-if="dialog === 'stock'" :product="{ id, name: form.name, stock: form.stock }" @close="dialog = null" @saved="stockSaved" />
    <Modal v-if="dialog === 'delete'" title="លុបទំនិញនេះ?" @close="dialog = null">
        <p>«{{ form.name }}» និងប្រវត្តិស្តុករបស់វានឹងត្រូវលុប។ វិក្កយបត្រចាស់ៗនៅដដែល។ បើគ្រាន់តែមិនចង់ឲ្យអតិថិជនឃើញ សូមដោះធីក «បង្ហាញឲ្យអតិថិជនឃើញ» ជំនួសវិញ។</p>
        <div class="mt-5 flex justify-end gap-2"><button type="button" class="btn btn-line" @click="dialog = null">មិនលុប</button><button type="button" class="btn btn-bad" :disabled="busy" @click="remove">លុបទំនិញ</button></div>
    </Modal>
</template>
