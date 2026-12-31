<script setup>
import { computed, reactive, ref, watch } from 'vue';
import api from '../../api';
import BarChart from '../../components/BarChart.vue';
import Icon from '../../components/Icon.vue';
import { CHANNELS, daysAgo, isoDay, khr, PAYMENTS, shortDay, usd } from '../../format';
import { onLive } from '../../live';
import { may, toast, toastError } from '../../store';

const today = isoDay();
const now = new Date();
const presets = [
    ['ថ្ងៃនេះ', today, today],
    ['7 ថ្ងៃ', daysAgo(6), today],
    ['ខែនេះ', `${today.slice(0, 8)}01`, today],
    ['ខែមុន', isoDay(new Date(now.getFullYear(), now.getMonth() - 1, 1)), isoDay(new Date(now.getFullYear(), now.getMonth(), 0))],
    ['ឆ្នាំនេះ', `${today.slice(0, 4)}-01-01`, today],
];
const range = reactive({ from: presets[2][1], to: today });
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
    const khqr = { orders: p.aba.orders + p.acleda.orders, revenue: p.aba.revenue + p.acleda.revenue };
    return { ...p, khqr, received: p.cash.revenue + khqr.revenue + p.other.revenue };
});
const channelRows = computed(() => data.value.channels.map((c) => ({ ...c, name: CHANNELS[c.name] })));
// Cash, ABA and AC always show, even at zero; the rest only when there is something.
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
        <div class="flex flex-wrap items-center gap-2">
            <button v-for="[text, from, to] in presets" :key="text" type="button" class="btn px-4" :class="range.from === from && range.to === to ? 'btn-dark' : 'btn-line'" @click="Object.assign(range, { from, to })">{{ text }}</button>
            <div class="flex flex-wrap items-center gap-2 lg:ml-auto">
                <input v-model="range.from" type="date" class="field w-auto" :max="range.to" aria-label="ពីថ្ងៃ"><span>–</span><input v-model="range.to" type="date" class="field w-auto" :min="range.from" aria-label="ដល់ថ្ងៃ">
                <button type="button" class="btn btn-line border-ink px-4" :disabled="exporting || !data?.totals.orders" @click="exportExcel"><Icon name="download" />{{ exporting ? 'កំពុងរៀបចំ…' : 'ទាញយក Excel' }}</button>
            </div>
        </div>

        <p v-if="!data" class="py-20 text-center text-soft">{{ loading ? 'កំពុងផ្ទុក…' : 'មិនអាចផ្ទុកបានទេ' }}</p>
        <div v-else class="space-y-5" :class="loading && 'opacity-60'">
            <section class="panel grid grid-cols-2" :class="may('cost') ? 'lg:grid-cols-4' : 'lg:grid-cols-3'" aria-label="សង្ខេប">
                <div class="p-5"><p class="text-soft">ចំណូល</p><p class="text-2xl leading-normal font-bold">{{ usd(data.totals.revenue) }}</p></div>
                <div v-if="may('cost')" class="p-5"><p class="text-soft">ចំណេញ</p><p class="text-2xl leading-normal font-bold">{{ usd(data.totals.profit) }}</p><p class="num text-sm text-soft">{{ margin }}% នៃចំណូល</p></div>
                <div class="p-5"><p class="text-soft">វិក្កយបត្រ</p><p class="text-2xl leading-normal font-bold">{{ data.totals.orders }}</p></div>
                <div class="p-5"><p class="text-soft">បានបញ្ចុះតម្លៃ</p><p class="text-2xl leading-normal font-bold">{{ usd(data.totals.discount) }}</p></div>
            </section>

            <p v-if="!data.totals.orders" class="panel py-16 text-center text-soft">គ្មានការលក់ក្នុងរយៈពេលនេះទេ</p>
            <template v-else>
                <section class="panel">
                    <div class="flex flex-wrap items-baseline justify-between gap-x-4 px-5 pt-5 pb-3">
                        <h2 class="text-lg">ប្រាក់ទទួលបាន <span class="num">{{ usd(money.received) }}</span></h2>
                        <p class="text-sm text-soft">គិតតាមថ្ងៃលក់</p>
                    </div>
                    <div class="grid border-t border-line max-md:divide-y md:grid-cols-[1fr_2fr_1fr] md:divide-x divide-line">
                        <div class="p-5">
                            <p class="font-medium">សាច់ប្រាក់</p>
                            <p class="num text-2xl leading-normal font-bold">{{ usd(money.cash.revenue) }}</p>
                            <p class="num text-sm text-soft">{{ khr(money.cash.revenue) }}</p>
                            <p class="num text-sm text-soft">{{ money.cash.orders }} វិក្កយបត្រ · {{ share(money.cash) }}</p>
                        </div>
                        <div class="p-5">
                            <p class="flex flex-wrap items-baseline justify-between gap-x-3"><span class="font-medium">KHQR</span><span class="num text-[15px] text-soft">សរុប <b class="text-ink">{{ usd(money.khqr.revenue) }}</b> · {{ share(money.khqr) }}</span></p>
                            <div class="mt-3 grid grid-cols-2 gap-3">
                                <div v-for="[key, name] in [['aba', 'ABA'], ['acleda', 'AC (ACLEDA)']]" :key="key" class="rounded-lg bg-mist px-4 py-3">
                                    <p class="text-[15px]">{{ name }}</p>
                                    <p class="num text-2xl leading-normal font-bold">{{ usd(money[key].revenue) }}</p>
                                    <p class="num text-sm text-soft">{{ money[key].orders }} វិក្កយបត្រ · {{ share(money[key]) }}</p>
                                </div>
                            </div>
                        </div>
                        <div class="p-5">
                            <p class="font-medium">នៅជំពាក់</p>
                            <p class="num text-2xl leading-normal font-bold" :class="money.unpaid.revenue > 0 && 'text-warn'">{{ usd(money.unpaid.revenue) }}</p>
                            <p class="num text-sm text-soft">{{ money.unpaid.orders }} វិក្កយបត្រ · {{ share(money.unpaid) }}</p>
                            <p class="text-sm text-soft">មិនទាន់ទទួលប្រាក់</p>
                        </div>
                    </div>
                    <p v-if="money.other.orders" class="num border-t border-line px-5 py-3 text-[15px] text-soft">វិធីបង់ផ្សេងៗ (ទិន្នន័យចាស់)៖ {{ usd(money.other.revenue) }} · {{ money.other.orders }} វិក្កយបត្រ</p>
                </section>

                <section class="panel p-5">
                    <h2 class="mb-2 text-lg">ចំណូលតាមថ្ងៃ</h2>
                    <BarChart :days="data.daily" />
                </section>

                <section class="panel">
                    <h2 class="px-5 pt-5 pb-1 text-lg">ប្រាក់ប្រចាំថ្ងៃ</h2>
                    <div class="table-wrap max-h-96 overflow-y-auto">
                        <table class="table">
                            <thead class="sticky top-0 bg-white"><tr><th>ថ្ងៃ</th><th class="r">សាច់ប្រាក់</th><th class="r">KHQR ABA</th><th class="r">KHQR AC</th><th class="r">ជំពាក់</th><th class="r">សរុប</th></tr></thead>
                            <tbody>
                                <tr v-for="d in activeDays" :key="d.date">
                                    <td class="num">{{ shortDay(d.date) }}/{{ d.date.slice(0, 4) }}</td>
                                    <td v-for="key in ['cash', 'aba', 'acleda', 'unpaid']" :key="key" class="r" :class="!d[key] && 'text-soft'">{{ d[key] ? usd(d[key]) : '—' }}</td>
                                    <td class="r font-medium">{{ usd(d.revenue) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <div class="grid items-start gap-5 lg:grid-cols-[1.7fr_1fr]">
                    <section class="panel">
                        <h2 class="px-5 pt-5 text-lg">ទំនិញលក់ដាច់</h2>
                        <p class="px-5 text-sm text-soft">មុនដកបញ្ចុះតម្លៃលើវិក្កយបត្រ</p>
                        <div class="table-wrap">
                            <table class="table"><thead><tr><th>ទំនិញ</th><th class="r">ចំនួន</th><th class="r">ចំណូល</th><th v-if="may('cost')" class="r">ចំណេញ</th></tr></thead>
                                <tbody><tr v-for="p in data.products" :key="p.name"><td>{{ p.name }}</td><td class="r">{{ p.qty }}</td><td class="r">{{ usd(p.revenue) }}</td><td v-if="may('cost')" class="r">{{ usd(p.profit) }}</td></tr></tbody>
                            </table>
                        </div>
                    </section>
                    <div class="space-y-5">
                        <section v-for="[title, rows] in [['លក់តាម', channelRows], ['បង់តាម', paymentRows]]" :key="title" class="panel pb-2">
                            <h2 class="px-5 pt-5 pb-1 text-lg">{{ title }}</h2>
                            <table class="table"><tbody><tr v-for="r in rows" :key="r.name"><td class="pl-5!">{{ r.name }}</td><td class="r text-soft">{{ r.orders }}</td><td class="r pr-5! font-medium">{{ usd(r.revenue) }}</td></tr></tbody></table>
                        </section>
                    </div>
                </div>
            </template>
        </div>
    </div>
</template>
