<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { alarm, stopAlarm } from '../alarm';
import api from '../api';
import Icon from '../components/Icon.vue';
import LocalNotice from '../components/LocalNotice.vue';
import NetNotice from '../components/NetNotice.vue';
import OrderAlarm from '../components/OrderAlarm.vue';
import PrinterDialog from '../components/PrinterDialog.vue';
import { ROLES } from '../format';
import { forgetAnswers } from '../kept';
import { useNewOrders } from '../newOrders';
import { appVersion, lookForUpdate } from '../phoneApp';
import { clearCart } from '../posCart';
import { choosing, printer } from '../printer';
import { stopPush } from '../push';
import { adminHome, auth, loadShop, mayOpen, shop, toast, toastError } from '../store';
import { sendSales, unsent } from '../unsent';

const route = useRoute();
const router = useRouter();
const open = ref(false);
const waiting = useNewOrders();

const menu = [
    [['dashboard', 'grid', 'ផ្ទាំងគ្រប់គ្រង'], ['pos', 'till', 'POS លក់ទំនិញ'], ['sales', 'receipt', 'ការលក់', ['sale']], ['orders', 'cart', 'ការបញ្ជាទិញ', ['order']], ['customers', 'users', 'អតិថិជន'], ['expenses', 'wallet', 'ចំណាយ'], ['reports', 'chart', 'របាយការណ៍']],
    [['products', 'box', 'ទំនិញ', ['product-new', 'product-edit', 'labels']], ['categories', 'tag', 'ប្រភេទទំនិញ'], ['promotions', 'gift', 'Promotion'], ['stock', 'layers', 'ប្រវត្តិស្តុក']],
    [['users', 'key', 'អ្នកប្រើប្រាស់'], ['settings', 'gear', 'ការកំណត់']],
];
// Pages the account may not open stay out of its menu.
const groups = computed(() => menu.map((g) => g.filter(([name]) => mayOpen(router.resolve({ name }).meta))).filter((g) => g.length));
const isOn = ([name, , , also = []]) => route.name === name || also.includes(route.name);

if (!shop.ready) loadShop().catch(toastError);
watch(() => route.fullPath, () => { open.value = false; });

async function logout() {
    if (unsent.value.length) await sendSales(true);
    if (unsent.value.length) return toast('មានវិក្កយបត្រមិនទាន់ផ្ញើ។ សូមភ្ជាប់ Internet សិន មុនចាកចេញ', true);
    try {
        await stopPush();
        await api.post('logout');
        stopAlarm();
        auth.user = null;
        await forgetAnswers();
        clearCart();
        // Full reload: Laravel issues a fresh session and CSRF cookie.
        location.assign('/admin/login');
    } catch (e) {
        toastError(e);
    }
}
</script>

<template>
    <div class="min-h-screen bg-mist lg:pl-60 print:bg-white print:p-0">
        <div v-if="open" class="no-print fixed inset-0 z-30 bg-black/50 lg:hidden" @click="open = false" />
        <aside class="on-dark no-print fixed inset-y-0 left-0 z-40 flex w-60 flex-col overflow-y-auto bg-ink text-white transition-[translate,visibility] lg:visible lg:translate-x-0" :class="open ? 'visible translate-x-0' : 'invisible -translate-x-full'">
            <RouterLink :to="adminHome()" class="flex items-center gap-3 px-5 py-5">
                <img src="/images/logo-mark.png" alt="" class="h-9 w-auto invert">
                <img src="/images/logo-word.png" alt="Muoy Shop" class="h-3.5 w-auto invert">
            </RouterLink>
            <nav class="flex-1 px-3" aria-label="ម៉ឺនុយគ្រប់គ្រង">
                <ul v-for="(group, i) in groups" :key="i" class="space-y-0.5 py-3" :class="i && 'border-t border-white/15'">
                    <li v-for="item in group" :key="item[0]">
                        <RouterLink :to="{ name: item[0] }" class="flex min-h-11 items-center gap-3 rounded-lg px-3 text-[15px]" :class="isOn(item) ? 'bg-white font-medium text-ink' : 'text-neutral-300 hover:bg-white/10 hover:text-white'">
                            <Icon :name="item[1]" />{{ item[2] }}
                            <span v-if="item[0] === 'orders' && waiting" class="num ml-auto min-w-6 rounded-full bg-bad px-1.5 text-center text-sm font-bold text-white" :aria-label="`ថ្មី ${waiting}`">{{ waiting }}</span>
                        </RouterLink>
                    </li>
                </ul>
            </nav>
            <div class="border-t border-white/15 p-3 text-[15px]">
                <p v-if="auth.user" class="px-3 pb-2"><span class="block truncate font-medium">{{ auth.user.name }}</span><span class="text-sm text-neutral-400">{{ ROLES[auth.user.role] }}</span></p>
                <a href="/" target="_blank" class="flex min-h-11 items-center gap-3 rounded-lg px-3 text-neutral-300 hover:bg-white/10 hover:text-white"><Icon name="globe" />មើល Website</a>
                <button type="button" class="flex min-h-11 w-full items-center gap-3 rounded-lg px-3 text-neutral-300 hover:bg-white/10 hover:text-white" @click="open = false; choosing = true"><Icon name="print" />ម៉ាស៊ីនបោះពុម្ព<span class="num ml-auto text-sm text-neutral-400">{{ printer.paper }} MM</span></button>
                <button type="button" class="flex min-h-11 w-full items-center gap-3 rounded-lg px-3 text-neutral-300 hover:bg-white/10 hover:text-white" @click="open = false; alarm.settings = true"><Icon name="bell" />សំឡេង Order<span class="ml-auto text-sm text-neutral-400">{{ alarm.sound ? 'បើក' : 'បិទ' }}</span></button>
                <button v-if="appVersion" type="button" class="flex min-h-11 w-full items-center gap-3 rounded-lg px-3 text-neutral-300 hover:bg-white/10 hover:text-white" @click="lookForUpdate"><Icon name="download" />Update App<span class="num ml-auto text-sm text-neutral-400">{{ appVersion }}</span></button>
                <button type="button" class="flex min-h-11 w-full items-center gap-3 rounded-lg px-3 text-neutral-300 hover:bg-white/10 hover:text-white" @click="logout"><Icon name="exit" />ចាកចេញ</button>
            </div>
        </aside>

        <header class="no-print sticky top-0 z-20 flex h-16 items-center gap-2 border-b border-line bg-white px-4 sm:px-6">
            <button type="button" class="icon-btn -ml-2 text-ink lg:hidden" aria-label="បើកម៉ឺនុយ" @click="open = true"><Icon name="menu" /></button>
            <h1 class="truncate text-xl">{{ route.meta.title }}</h1>
            <div class="ml-auto flex shrink-0 gap-2">
                <RouterLink v-if="waiting" :to="{ name: 'orders', query: { status: 'new' } }" class="btn btn-line num px-4 lg:hidden" :aria-label="`ការបញ្ជាទិញថ្មី ${waiting}`"><Icon name="cart" />{{ waiting }}</RouterLink>
                <RouterLink :to="{ name: 'pos' }" class="btn btn-dark px-4"><Icon name="till" />POS</RouterLink>
            </div>
        </header>
        <LocalNotice />
        <NetNotice />
        <OrderAlarm />
        <PrinterDialog v-if="choosing" />

        <main class="mx-auto max-w-[100rem] p-4 sm:p-6 print:p-0">
            <RouterView :key="route.path" />
        </main>
    </div>
</template>
