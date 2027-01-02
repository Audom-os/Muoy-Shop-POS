<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import api from '../../api';
import BarChart from '../../components/BarChart.vue';
import ExpenseDialog from '../../components/ExpenseDialog.vue';
import ExpenseList from '../../components/ExpenseList.vue';
import Icon from '../../components/Icon.vue';
import PeriodPicker from '../../components/PeriodPicker.vue';
import ProductSales from '../../components/ProductSales.vue';
import TopList from '../../components/TopList.vue';
import { CHANNELS, isoDay, khr, PAYMENTS, shortDay, usd } from '../../format';
import { onLive } from '../../live';
import { may, toast, toastError } from '../../store';

const route = useRoute();
const router = useRouter();
const today = isoDay();
const asked = route.query;
const range = reactive({ from: asked.from ?? today, to: asked.to ?? today, by: asked.by === 'qty' ? 'qty' : 'revenue' });
const item = ref(asked.item ?? null); // the best seller whose invoices are open
const data = ref(null);
const loading = ref(false);
const spending = ref(null); // { expense } while the window for expenses is open
let latest = 0;

// In the address, so that the way back from an invoice ends where it began.
watch([range, item], () => router.replace({ query: { ...range, ...(item.value ? { item: item.value } : {}) } }));

async function load() {
    if (!range.from || !range.to) return;
    const mine = ++latest;
    loading.value = true;
    try {
        const result = await api.get('admin/reports', { ...range });
        if (mine === latest) data.value = result;
    } catch (e) {
        if (mine === latest) toastError(e);
    } finally {
        if (mine === latest) loading.value = false;
    }
}
watch(range, load, { immediate: true });

onLive('admin', async () => {
    const mine = latest;
    if (loading.value || !range.from || !range.to) return;
    const result = await api.get('admin/reports', { ...range }).catch(() => null);
    if (result && mine === latest) data.value = result;
});

const exporting = ref(false);
async function exportExcel() {
    exporting.value = true;
    try {
        await api.download('admin/reports/export', { ...range });
        toast('បានទាញយក File Excel');
    } catch (e) {
        toastError(e);
    } finally {
        exporting.value = false;
    }
}

const activeDays = computed(() => data.value.daily.filter((d) => d.orders || d.expenses).reverse());
const money = computed(() => {
    const p = data.value.payments;
    return { ...p, received: p.cash.revenue + p.aba.revenue + p.acleda.revenue + p.other.revenue };
});
const channelRows = computed(() => data.value.channels.map((c) => ({ ...c, name: CHANNELS[c.name] })));
// Cash and KHQR always show, even at zero; the rest only when there is something.
const paymentRows = computed(() => {
    const p = data.value.payments;
    return [
        ...Object.entries(PAYMENTS).map(([key, name]) => ({ name, ...p[key] })),
        ...[['unpaid', 'នៅជំពាក់'], ['other', 'ផ្សេងៗ']].filter(([key]) => p[key].orders).map(([key, name]) => ({ name, ...p[key] })),
    ];
});
const share = (part) => (data.value.totals.revenue ? `${Math.round((part.revenue / data.value.totals.revenue) * 100)}%` : '0%');
const margin = computed(() => (data.value.totals.revenue ? Math.round((data.value.totals.profit / data.value.totals.revenue) * 100) : 0));
</script>

<template>
    <div class="space-y-5">
        <PeriodPicker v-model:from="range.from" v-model:to="range.to">
            <button type="button" class="btn btn-line border-ink px-4 max-sm:col-span-2" :disabled="exporting || !(data?.totals.orders || data?.totals.expenses_count)" @click="exportExcel"><Icon name="download" />{{ exporting ? 'កំពុងរៀបចំ…' : 'ទាញយក Excel' }}</button>
        </PeriodPicker>

        <p v-if="!data" class="py-20 text-center text-soft">{{ loading ? 'កំពុងផ្ទុក…' : 'មិនអាចផ្ទុកបានទេ' }}</p>
        <div v-else class="space-y-5" :class="loading && 'opacity-60'">
            <section class="panel grid grid-cols-2 gap-px overflow-hidden bg-line! *:bg-white *:p-4 sm:*:p-5" :class="may('cost') ? 'lg:grid-cols-3' : 'lg:grid-cols-5'" aria-label="សង្ខេប">
                <div><p class="text-soft">ចំណូល</p><p class="text-2xl leading-normal font-bold">{{ usd(data.totals.revenue) }}</p></div>
                <div><p class="text-soft">ចំណាយ</p><p class="text-2xl leading-normal font-bold">{{ usd(-data.totals.expenses) }}</p></div>
                <div :class="!may('cost') && 'max-lg:col-span-2'"><p class="text-soft">នៅសល់</p><p class="text-2xl leading-normal font-bold" :class="data.totals.left < 0 && 'text-bad'">{{ usd(data.totals.left) }}</p><p class="text-sm text-soft">ចំណូល ដក ចំណាយ</p></div>
                <div v-if="may('cost')"><p class="text-soft">ចំណេញ</p><p class="text-2xl leading-normal font-bold">{{ usd(data.totals.profit) }}</p><p class="num text-sm text-soft">{{ margin }}% នៃចំណូល<template v-if="data.totals.expenses"> · មុនដកចំណាយ</template></p></div>
                <div><p class="text-soft">វិក្កយបត្រ</p><p class="text-2xl leading-normal font-bold">{{ data.totals.orders }}</p></div>
                <div><p class="text-soft">បានបញ្ចុះតម្លៃ</p><p class="text-2xl leading-normal font-bold">{{ usd(data.totals.discount) }}</p></div>
            </section>

            <section v-if="data.expenses.length || may('expenses')" class="panel overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-5 py-3">
                    <h2 class="text-lg">ចំណាយ <span v-if="!data.expenses.length" class="text-[15px] font-normal text-soft">មិនទាន់មាន</span></h2>
                    <button v-if="may('expenses')" type="button" class="btn btn-line px-4" @click="spending = {}"><Icon name="plus" />បន្ថែមចំណាយ</button>
                </div>
                <ExpenseList v-if="data.expenses.length" class="border-t border-line" :rows="data.expenses" @open="spending = { expense: $event }" />
                <RouterLink v-if="data.totals.expenses_count > data.expenses.length && may('expenses')" :to="{ name: 'expenses', query: { from: range.from, to: range.to } }" class="flex min-h-12 items-center justify-center border-t border-line text-[15px] font-medium hover:bg-mist">បង្ហាញទាំង {{ data.totals.expenses_count }}</RouterLink>
            </section>

            <p v-if="!data.totals.orders" class="panel py-16 text-center text-soft">គ្មានការលក់ក្នុងរយៈពេលនេះទេ</p>
            <template v-else>
                <section class="panel">
                    <div class="flex flex-wrap items-baseline justify-between gap-x-4 px-5 pt-5 pb-3">
                        <h2 class="text-lg">ប្រាក់ទទួលបាន <span class="num">{{ usd(money.received) }}</span></h2>
                        <p class="text-sm text-soft">គិតតាមថ្ងៃលក់</p>
                    </div>
                    <div class="grid grid-cols-2 gap-px overflow-hidden rounded-b-xl border-t border-line bg-line *:bg-white *:p-4 sm:*:p-5 xl:grid-cols-4">
                        <div v-for="(text, key) in PAYMENTS" :key="key">
                            <p class="font-medium">{{ text }}</p>
                            <p class="num text-2xl leading-normal font-bold">{{ usd(money[key].revenue) }}</p>
                            <p class="num text-sm text-soft">{{ khr(money[key].revenue) }}</p>
                            <p class="num text-sm text-soft">{{ money[key].orders }} វិក្កយបត្រ · {{ share(money[key]) }}</p>
                        </div>
                        <div>
                            <p class="font-medium">នៅជំពាក់</p>
                            <p class="num text-2xl leading-normal font-bold" :class="money.unpaid.revenue > 0 && 'text-warn'">{{ usd(money.unpaid.revenue) }}</p>
                            <p class="num text-sm text-soft">{{ money.unpaid.orders }} វិក្កយបត្រ · {{ share(money.unpaid) }}</p>
                            <p class="text-sm text-soft">មិនទាន់ទទួលប្រាក់</p>
                        </div>
                    </div>
                    <p v-if="money.other.orders" class="num border-t border-line px-5 py-3 text-[15px] text-soft">វិធីបង់ផ្សេងៗ (ទិន្នន័យចាស់)៖ {{ usd(money.other.revenue) }} · {{ money.other.orders }} វិក្កយបត្រ</p>
                </section>

                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div><h2 class="text-lg">លក់ដាច់ជាងគេ</h2><p class="text-sm text-soft">ចុចលើទំនិញ ដើម្បីមើលវិក្កយបត្រ · មុនដកបញ្ចុះតម្លៃលើវិក្កយបត្រ</p></div>
                    <div class="flex gap-2"><button v-for="[key, text] in [['revenue', 'តាមចំណូល'], ['qty', 'តាមចំនួន']]" :key="key" type="button" class="btn px-4" :class="range.by === key ? 'btn-dark' : 'btn-line'" :aria-pressed="range.by === key" @click="range.by = key">{{ text }}</button></div>
                </div>
                <div class="grid items-start gap-5 lg:grid-cols-2">
                    <TopList title="Top ទំនិញ" :rows="data.products" :by="data.by" photos opens :profit="may('cost')" @open="item = $event" />
                    <TopList title="Top ប្រភេទ" :rows="data.categories" :by="data.by" :profit="may('cost')" />
                </div>

                <!-- One day has nothing to compare: its money is above. -->
                <section v-if="data.daily.length > 1" class="panel p-5">
                    <h2 class="mb-2 text-lg">ចំណូលតាមថ្ងៃ</h2>
                    <BarChart :days="data.daily" />
                </section>

                <section v-if="data.daily.length > 1" class="panel">
                    <h2 class="px-5 pt-5 pb-1 text-lg">ប្រាក់ប្រចាំថ្ងៃ</h2>
                    <div class="table-wrap max-h-96 overflow-y-auto">
                        <table class="table">
                            <thead class="sticky top-0 bg-white"><tr><th>ថ្ងៃ</th><th v-for="(text, key) in PAYMENTS" :key="key" class="r">{{ text }}</th><th class="r">ជំពាក់</th><th class="r">សរុប</th><template v-if="data.totals.expenses"><th class="r">ចំណាយ</th><th class="r">នៅសល់</th></template></tr></thead>
                            <tbody>
                                <tr v-for="d in activeDays" :key="d.date">
                                    <td class="num">{{ shortDay(d.date) }}/{{ d.date.slice(0, 4) }}</td>
                                    <td v-for="key in [...Object.keys(PAYMENTS), 'unpaid']" :key="key" class="r" :class="!d[key] && 'text-soft'">{{ d[key] ? usd(d[key]) : '—' }}</td>
                                    <td class="r font-medium">{{ usd(d.revenue) }}</td>
                                    <template v-if="data.totals.expenses"><td class="r" :class="!d.expenses && 'text-soft'">{{ d.expenses ? usd(-d.expenses) : '—' }}</td><td class="r font-medium">{{ usd(d.revenue - d.expenses) }}</td></template>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <div class="grid items-start gap-5 lg:grid-cols-2">
                    <section v-for="[title, rows] in [['លក់តាម', channelRows], ['បង់តាម', paymentRows]]" :key="title" class="panel pb-2">
                        <h2 class="px-5 pt-5 pb-1 text-lg">{{ title }}</h2>
                        <table class="table"><tbody><tr v-for="r in rows" :key="r.name"><td class="pl-5!">{{ r.name }}</td><td class="r text-soft">{{ r.orders }}</td><td class="r pr-5! font-medium">{{ usd(r.revenue) }}</td></tr></tbody></table>
                    </section>
                </div>
            </template>
        </div>
        <ProductSales v-if="item" :name="item" :from="range.from" :to="range.to" @close="item = null" />
        <ExpenseDialog v-if="spending" :expense="spending.expense" :day="range.to < today ? range.to : today" @close="spending = null" @saved="load" />
    </div>
</template>
