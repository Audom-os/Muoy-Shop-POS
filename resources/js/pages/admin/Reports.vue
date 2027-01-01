<script setup>
import { computed, reactive, ref, watch } from 'vue';
import api from '../../api';
import BarChart from '../../components/BarChart.vue';
import Icon from '../../components/Icon.vue';
import TopList from '../../components/TopList.vue';
import { CHANNELS, daysAgo, isoDay, khr, PAYMENTS, shortDay, usd } from '../../format';
import { onLive } from '../../live';
import { may, toast, toastError } from '../../store';

const today = isoDay();
const now = new Date();
const presets = [
    ['ថ្ងៃនេះ', today, today],
    ['ម្សិលមិញ', daysAgo(1), daysAgo(1)],
    ['7 ថ្ងៃ', daysAgo(6), today],
    ['ខែនេះ', `${today.slice(0, 8)}01`, today],
    ['ខែមុន', isoDay(new Date(now.getFullYear(), now.getMonth() - 1, 1)), isoDay(new Date(now.getFullYear(), now.getMonth(), 0))],
    ['ឆ្នាំនេះ', `${today.slice(0, 4)}-01-01`, today],
];
const range = reactive({ from: today, to: today, by: 'revenue' });
const picked = ref('ថ្ងៃនេះ'); // by name: on 1 January today, this month and this year are the same dates
const data = ref(null);
const loading = ref(false);
let latest = 0;

watch(range, async () => {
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
}, { immediate: true });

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

const activeDays = computed(() => data.value.daily.filter((d) => d.orders).reverse());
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
        <div class="grid grid-cols-3 items-center gap-2 sm:flex sm:flex-wrap">
            <button v-for="[text, from, to] in presets" :key="text" type="button" class="btn px-2 sm:px-4" :class="picked === text ? 'btn-dark' : 'btn-line'" :aria-pressed="picked === text" @click="picked = text; Object.assign(range, { from, to })">{{ text }}</button>
            <div class="col-span-3 grid grid-cols-2 items-center gap-2 sm:flex sm:flex-wrap lg:ml-auto">
                <input v-model="range.from" type="date" @input="picked = null" class="field sm:w-auto" :max="range.to" aria-label="ពីថ្ងៃ"><span class="max-sm:hidden">–</span><input v-model="range.to" type="date" @input="picked = null" class="field sm:w-auto" :min="range.from" aria-label="ដល់ថ្ងៃ">
                <button type="button" class="btn btn-line border-ink px-4 max-sm:col-span-2" :disabled="exporting || !data?.totals.orders" @click="exportExcel"><Icon name="download" />{{ exporting ? 'កំពុងរៀបចំ…' : 'ទាញយក Excel' }}</button>
            </div>
        </div>

        <p v-if="!data" class="py-20 text-center text-soft">{{ loading ? 'កំពុងផ្ទុក…' : 'មិនអាចផ្ទុកបានទេ' }}</p>
        <div v-else class="space-y-5" :class="loading && 'opacity-60'">
            <section class="panel grid grid-cols-2 gap-px overflow-hidden bg-line! *:bg-white *:p-4 sm:*:p-5" :class="may('cost') ? 'lg:grid-cols-4' : 'lg:grid-cols-3'" aria-label="សង្ខេប">
                <div :class="!may('cost') && 'max-lg:col-span-2'"><p class="text-soft">ចំណូល</p><p class="text-2xl leading-normal font-bold">{{ usd(data.totals.revenue) }}</p></div>
                <div v-if="may('cost')"><p class="text-soft">ចំណេញ</p><p class="text-2xl leading-normal font-bold">{{ usd(data.totals.profit) }}</p><p class="num text-sm text-soft">{{ margin }}% នៃចំណូល</p></div>
                <div><p class="text-soft">វិក្កយបត្រ</p><p class="text-2xl leading-normal font-bold">{{ data.totals.orders }}</p></div>
                <div><p class="text-soft">បានបញ្ចុះតម្លៃ</p><p class="text-2xl leading-normal font-bold">{{ usd(data.totals.discount) }}</p></div>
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
                    <div><h2 class="text-lg">លក់ដាច់ជាងគេ</h2><p class="text-sm text-soft">មុនដកបញ្ចុះតម្លៃលើវិក្កយបត្រ</p></div>
                    <div class="flex gap-2"><button v-for="[key, text] in [['revenue', 'តាមចំណូល'], ['qty', 'តាមចំនួន']]" :key="key" type="button" class="btn px-4" :class="range.by === key ? 'btn-dark' : 'btn-line'" :aria-pressed="range.by === key" @click="range.by = key">{{ text }}</button></div>
                </div>
                <div class="grid items-start gap-5 lg:grid-cols-2">
                    <TopList title="Top ទំនិញ" :rows="data.products" :by="data.by" photos :profit="may('cost')" />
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
                            <thead class="sticky top-0 bg-white"><tr><th>ថ្ងៃ</th><th v-for="(text, key) in PAYMENTS" :key="key" class="r">{{ text }}</th><th class="r">ជំពាក់</th><th class="r">សរុប</th></tr></thead>
                            <tbody>
                                <tr v-for="d in activeDays" :key="d.date">
                                    <td class="num">{{ shortDay(d.date) }}/{{ d.date.slice(0, 4) }}</td>
                                    <td v-for="key in [...Object.keys(PAYMENTS), 'unpaid']" :key="key" class="r" :class="!d[key] && 'text-soft'">{{ d[key] ? usd(d[key]) : '—' }}</td>
                                    <td class="r font-medium">{{ usd(d.revenue) }}</td>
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
    </div>
</template>
