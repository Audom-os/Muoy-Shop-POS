<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import api from '../../api';
import ColourPicker from '../../components/ColourPicker.vue';
import Icon from '../../components/Icon.vue';
import ProductCard from '../../components/ProductCard.vue';
import ProductImage from '../../components/ProductImage.vue';
import { khr, usd } from '../../format';
import { onLive } from '../../live';
import { promoText } from '../../promo';
import { vReveal } from '../../reveal';
import { setTitle } from '../../router';
import { add, inCart } from '../../shopCart';
import { shop, toast } from '../../store';
import NotFound from './NotFound.vue';

const route = useRoute();
const router = useRouter();
const product = ref(null);
const options = ref([]);
const related = ref([]);
const shown = ref(0);
const error = ref(null);

function show(item) {
    product.value = item;
    shown.value = 0;
    setTitle(item.name);
}

async function load(id) {
    // Every colour came with the first one, so changing colour needs no loading.
    const colour = options.value.find((o) => o.id === Number(id));
    if (colour) return show(colour);
    product.value = null;
    error.value = null;
    try {
        const data = await api.get(`shop/products/${id}`);
        if (id !== route.params.id) return;
        options.value = data.options;
        related.value = data.related;
        show(data.product);
    } catch (e) {
        error.value = e;
    }
}
watch(() => route.params.id, (id) => { if (route.name === 'product') load(id); }, { immediate: true });

// New prices and stock, with the same colour and photo still in view.
onLive('shop', async () => {
    const { id } = route.params;
    if (!product.value) return;
    const data = await api.get(`shop/products/${id}`).catch(() => null);
    if (!data || id !== route.params.id) return;
    options.value = data.options;
    related.value = data.related;
    if (shown.value >= data.product.images.length) shown.value = 0;
    product.value = data.product;
});

// The address follows the colour, so a shared link opens the colour that was being viewed.
const pick = (id) => router.replace({ name: 'product', params: { id }, state: { sameItem: true } });

const price = computed(() => product.value.sale_price ?? product.value.price);

function toCart() {
    // The number on the cart and the button beside this one show that it worked.
    if (!add(product.value)) toast('កន្ត្រកពេញហើយ', true);
}

// Opens Telegram with the product name, price and link already typed.
const telegram = computed(() => {
    const url = shop.settings.telegram;
    if (!url) return null;
    const text = `សួស្ដី! ខ្ញុំចង់កុម្ម៉ង់៖ ${product.value.name} (${product.value.sku}) ${usd(price.value)}\n${location.origin}/product/${product.value.id}`;
    return `${url}${url.includes('?') ? '&' : '?'}text=${encodeURIComponent(text)}`;
});
</script>

<template>
    <NotFound v-if="error?.status === 404" />
    <div v-else-if="error" class="py-24 text-center">
        <p>{{ error.message }}</p>
        <button type="button" class="btn btn-dark mt-4" @click="load(route.params.id)">ព្យាយាមម្ដងទៀត</button>
    </div>
    <p v-else-if="!product" class="min-h-screen py-24 text-center text-soft">កំពុងផ្ទុក…</p>
    <div v-else class="mx-auto max-w-7xl px-4 pt-6 sm:px-6">
        <nav class="mb-4 flex flex-wrap gap-x-2 text-[15px] text-soft" aria-label="ទីតាំង">
            <RouterLink :to="{ name: 'shop' }" class="hover:text-ink hover:underline">ទំនិញ</RouterLink><span>/</span>
            <RouterLink :to="{ name: 'shop', query: { category: product.category.id } }" class="hover:text-ink hover:underline">{{ product.category.name }}</RouterLink>
        </nav>

        <div class="grid gap-8 md:grid-cols-2 lg:gap-14">
            <div class="rise">
                <ProductImage :key="`${product.id}-${shown}`" :src="product.images[shown]" :icon="product.category.icon" :alt="product.name" full eager class="rounded-xl [&>*]:animate-[fade_.15s_ease-out]" />
                <div v-if="product.images.length > 1" class="mt-3 grid grid-cols-6 gap-2">
                    <button v-for="(img, i) in product.images" :key="img" type="button" class="overflow-hidden rounded-lg border-2 transition-colors" :class="i === shown ? 'border-ink' : 'border-transparent'" :aria-label="`រូបទី ${i + 1}`" :aria-pressed="i === shown" @click="shown = i">
                        <ProductImage :src="img" />
                    </button>
                </div>
            </div>

            <div class="rise md:py-4" style="--wait: .05s">
                <h1 class="text-3xl">{{ options.length > 1 ? product.title : product.name }}</h1>
                <p class="num mt-1 text-[15px] text-soft">កូដ {{ product.sku }}</p>
                <p class="num mt-5 flex flex-wrap items-baseline gap-x-3">
                    <span class="text-4xl font-bold">{{ usd(price) }}</span>
                    <s v-if="product.sale_price != null" class="text-xl text-soft">{{ usd(product.price) }}</s>
                </p>
                <p class="num text-lg text-soft">{{ khr(price) }}</p>
                <p v-if="product.promo" class="num mt-4 rounded-lg bg-bad-bg px-4 py-3 text-bad"><b>{{ product.promo.name }}</b><template v-if="product.promo.free"> — យក {{ product.promo.buy + product.promo.free }} បង់តែ {{ product.promo.buy }}។ លាយទំនិញក្នុងប្រភេទ «{{ product.category.name }}» ដែលមាន Promotion នេះក៏បាន ថែមមុខថោកជាងគេ</template><template v-else-if="product.promo.name !== promoText(product.promo)"> — {{ promoText(product.promo) }}</template></p>
                <ColourPicker v-if="options.length > 1" class="mt-6" :options="options" :selected="product.id" @pick="pick" />
                <p class="mt-4 font-medium" :class="product.in_stock ? 'text-good' : 'text-bad'">{{ product.in_stock ? 'មានក្នុងស្តុក' : 'អស់ស្តុក — សួរហាងពីថ្ងៃមកថ្មី' }}</p>

                <div v-if="product.in_stock" class="mt-6 flex flex-wrap gap-3">
                    <button type="button" class="btn btn-dark min-h-12 flex-1 sm:flex-none sm:px-8" @click="toCart"><Icon name="cart" />ដាក់ក្នុងកន្ត្រក</button>
                    <RouterLink v-if="inCart(product.id)" :to="{ name: 'cart' }" class="btn btn-line num min-h-12 flex-1 sm:flex-none">មើលកន្ត្រក ({{ inCart(product.id).quantity }})</RouterLink>
                </div>
                <div class="flex flex-wrap gap-3" :class="product.in_stock ? 'mt-3' : 'mt-6'">
                    <a v-if="telegram" :href="telegram" target="_blank" rel="noopener" class="btn min-h-12 flex-1 sm:flex-none" :class="product.in_stock ? 'btn-line' : 'btn-dark sm:px-8'"><Icon name="send" />{{ product.in_stock ? 'កុម្ម៉ង់តាម Telegram' : 'សួរតាម Telegram' }}</a>
                    <a v-if="shop.settings.phone" :href="`tel:${shop.settings.phone.replace(/\s/g, '')}`" class="btn btn-line num min-h-12 flex-1 sm:flex-none"><Icon name="phone" />{{ shop.settings.phone }}</a>
                </div>

                <div v-if="product.description" class="mt-8 border-t border-line pt-6">
                    <h2 class="mb-2 text-lg">អំពីទំនិញ</h2>
                    <p class="max-w-prose whitespace-pre-line">{{ product.description }}</p>
                </div>
            </div>
        </div>

        <section v-if="related.length" class="mt-20">
            <h2 v-reveal class="mb-5 text-2xl">{{ product.category.name }}ផ្សេងទៀត</h2>
            <div class="grid grid-cols-2 gap-x-4 gap-y-8 md:grid-cols-4 md:gap-x-6">
                <ProductCard v-for="p in related" :key="p.id" :product="p" />
            </div>
        </section>
    </div>
</template>
