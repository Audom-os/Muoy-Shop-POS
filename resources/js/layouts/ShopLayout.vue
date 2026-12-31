<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import Icon from '../components/Icon.vue';
import SearchBox from '../components/SearchBox.vue';
import WeAccept from '../components/WeAccept.vue';
import { setTitle } from '../router';
import { count } from '../shopCart';
import { addressText, loadShop, mapLink, shop } from '../store';

const route = useRoute();
const router = useRouter();
const search = ref('');
const menuOpen = ref(false);
const failed = ref(false);

const links = [
    { to: { name: 'home' }, text: 'ទំព័រដើម', on: () => route.name === 'home' },
    { to: { name: 'shop' }, text: 'ទំនិញទាំងអស់', on: () => route.name === 'shop' && !route.query.sale },
    { to: { name: 'shop', query: { sale: 1 } }, text: 'បញ្ចុះតម្លៃ', on: () => route.name === 'shop' && !!route.query.sale },
];
const social = computed(() => [['Telegram', 'telegram'], ['Facebook', 'facebook'], ['TikTok', 'tiktok']]
    .map(([name, key]) => ({ name, url: shop.settings[key] })).filter((s) => s.url));

function start() {
    failed.value = false;
    loadShop().then(() => { if (!route.meta.ownTitle) setTitle(route.meta.title); }).catch(() => { failed.value = true; });
}
start();

// Results follow the typing: each short rest puts the words in the address, and the product list reads them there.
let sent = ''; // the words the address holds because of this box
let timer;

function find() {
    clearTimeout(timer);
    const typing = route.name === 'shop' && !!route.query.search;
    sent = search.value.trim();
    // One step in the history for the whole search, not one for every letter.
    router[typing ? 'replace' : 'push']({ name: 'shop', query: { ...(sent && { search: sent }), ...(route.name === 'shop' && route.query.sort && { sort: route.query.sort }) } });
    window.scrollTo({ top: 0 });
}

watch(search, (text) => {
    clearTimeout(timer);
    if (text.trim() !== sent) timer = setTimeout(find, text.trim() ? 150 : 0);
});

watch(() => route.fullPath, () => {
    menuOpen.value = false;
    const words = route.name === 'shop' ? String(route.query.search ?? '') : null;
    if (words === sent) return; // our own search: leave the box alone, more may have been typed by now
    clearTimeout(timer);
    sent = words ?? '';
    search.value = sent;
}, { immediate: true });
</script>

<template>
    <div class="shop flex min-h-screen flex-col">
        <header class="no-print sticky top-0 z-30 border-b border-line bg-white">
            <div class="mx-auto flex h-16 max-w-7xl items-center gap-3 px-4 sm:px-6">
                <RouterLink :to="{ name: 'home' }" class="flex items-center gap-2.5" :aria-label="shop.settings.shop_name || 'Muoy Shop'">
                    <img src="/images/logo-mark.png" alt="" width="342" height="399" class="h-9 w-auto">
                    <img src="/images/logo-word.png" alt="" width="900" height="107" class="h-3.5 w-auto">
                </RouterLink>

                <nav class="ml-8 hidden items-center gap-7 lg:flex" aria-label="ម៉ឺនុយ">
                    <RouterLink v-for="l in links" :key="l.text" :to="l.to" class="nav-link py-1 text-[15px]" :class="l.on() && 'is-on font-medium'">{{ l.text }}</RouterLink>
                </nav>

                <form role="search" class="ml-auto hidden w-64 md:block" @submit.prevent="find">
                    <SearchBox v-model="search" placeholder="ស្វែងរកទំនិញ" aria-label="ស្វែងរកទំនិញ" />
                </form>
                <RouterLink :to="{ name: 'cart' }" class="icon-btn relative ml-auto text-ink md:ml-0" :aria-label="`កន្ត្រក (${count})`">
                    <Icon name="cart" class="size-6" />
                    <span v-if="count" class="num absolute -top-0.5 -right-0.5 min-w-5 rounded-full bg-ink px-1 text-center text-xs leading-5 font-bold text-white">{{ count }}</span>
                </RouterLink>
                <button type="button" class="icon-btn -ml-2 text-ink lg:hidden" :aria-expanded="menuOpen" aria-label="ម៉ឺនុយ" @click="menuOpen = !menuOpen">
                    <Icon :name="menuOpen ? 'close' : 'menu'" />
                </button>
            </div>

            <!-- Phones: always in view, so searching takes no extra tap. -->
            <form role="search" class="px-4 pb-3 md:hidden" @submit.prevent="find">
                <SearchBox v-model="search" placeholder="ស្វែងរកទំនិញ" aria-label="ស្វែងរកទំនិញ" />
            </form>

            <Transition name="drop">
                <div v-if="menuOpen" class="border-t border-line px-4 pt-3 pb-4 lg:hidden">
                    <RouterLink v-for="l in links" :key="l.text" :to="l.to" class="block rounded-lg px-3 py-2.5" :class="l.on() && 'bg-mist font-medium'" @click="menuOpen = false">{{ l.text }}</RouterLink>
                </div>
            </Transition>
        </header>

        <main class="flex-1">
            <div v-if="failed" class="mx-auto max-w-md px-4 py-24 text-center">
                <p>មិនអាចផ្ទុកទិន្នន័យហាងបានទេ។</p>
                <button type="button" class="btn btn-dark mt-4" @click="start">ព្យាយាមម្ដងទៀត</button>
            </div>
            <!-- A new key per page replays the fade. Filters only change the query, so they keep the page;
                 product pages share a key so that changing the colour does not reload. -->
            <div v-else-if="shop.ready" :key="route.name === 'product' ? 'product' : route.path" class="fade"><RouterView /></div>
        </main>

        <footer id="contact" class="no-print on-dark mt-20 bg-ink text-white">
            <div class="mx-auto grid max-w-7xl gap-10 px-4 py-14 sm:px-6 md:grid-cols-[1.2fr_1fr_1fr]">
                <div>
                    <img src="/images/logo-full.png" alt="Muoy Shop — Fashion & accessories" width="1000" height="609" class="w-52 invert" loading="lazy">
                </div>
                <div>
                    <h2 class="mb-3 text-lg">ទាក់ទងហាង</h2>
                    <p v-if="shop.settings.phone"><a :href="`tel:${shop.settings.phone.replace(/\s/g, '')}`" class="num text-2xl font-bold hover:underline">{{ shop.settings.phone }}</a></p>
                    <p v-if="mapLink" class="mt-2"><a :href="mapLink" target="_blank" rel="noopener" class="text-neutral-300 underline underline-offset-4 hover:text-white">មើលទីតាំងហាងលើផែនទី</a></p>
                    <p v-else-if="addressText" class="mt-2 text-neutral-300">{{ addressText }}</p>
                    <p v-if="shop.settings.hours" class="mt-1 text-neutral-300">{{ shop.settings.hours }}</p>
                </div>
                <div v-if="social.length">
                    <h2 class="mb-3 text-lg">តាមដានយើង</h2>
                    <ul class="space-y-2">
                        <li v-for="s in social" :key="s.name"><a :href="s.url" target="_blank" rel="noopener" class="underline decoration-neutral-500 underline-offset-4 hover:decoration-white">{{ s.name }}</a></li>
                    </ul>
                </div>
            </div>
            <div class="mx-auto flex max-w-7xl flex-wrap items-center gap-x-6 gap-y-4 border-t border-white/15 px-4 py-5 text-[15px] text-neutral-300 sm:px-6">
                <RouterLink :to="{ name: 'returns' }" class="hover:text-white hover:underline">ប្ដូរ សងប្រាក់ និងដឹកជញ្ជូន</RouterLink>
                <RouterLink :to="{ name: 'privacy' }" class="hover:text-white hover:underline">ឯកជនភាព</RouterLink>
                <WeAccept class="md:ml-auto" />
            </div>
        </footer>
    </div>
</template>
