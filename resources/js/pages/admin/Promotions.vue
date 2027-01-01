<script setup>
import { computed, reactive, ref } from 'vue';
import api from '../../api';
import FormField from '../../components/FormField.vue';
import Icon from '../../components/Icon.vue';
import Modal from '../../components/Modal.vue';
import PromoBadge from '../../components/PromoBadge.vue';
import PromoCategories from '../../components/PromoCategories.vue';
import SwitchMark from '../../components/SwitchMark.vue';
import { onLive } from '../../live';
import { promoText } from '../../promo';
import { toast, toastError } from '../../store';

const list = ref(null);
const form = reactive({ id: null, name: '', type: 'free', buy: 2, free: 1, percent_off: '', is_active: true, products_count: 0 });
const open = ref(false);
const filling = ref(null); // the promotion whose categories are being chosen
const errors = ref({});
const busy = ref(false);

const load = () => api.get('admin/promotions').then((p) => { list.value = p; });
load().catch(toastError);
onLive('admin', () => load().catch(() => {}));

const complete = computed(() => (form.type === 'free' ? form.buy > 0 && form.free > 0 : form.percent_off > 0));
const suggested = computed(() => (complete.value ? promoText(form.type === 'free' ? { buy: form.buy, free: form.free } : { percent_off: form.percent_off }) : ''));
const example = computed(() => {
    if (!complete.value) return '';
    return form.type === 'free' ? `ភ្ញៀវយក ${Number(form.buy) + Number(form.free)} បង់តែ ${form.buy}។ លាយទំនិញខុសគ្នាក្នុងប្រភេទតែមួយក៏បាន (ឧ. ក្រវិល) ហើយថែមមុខថោកជាងគេ។` : `ទំនិញ $10.00 លក់ $${(10 * (1 - form.percent_off / 100)).toFixed(2)}។`;
});

function edit(p) {
    Object.assign(form, p
        ? { ...p, type: p.percent_off == null ? 'free' : 'percent', buy: p.buy ?? 2, free: p.free ?? 1, percent_off: p.percent_off ?? '', name: p.name === promoText(p) ? '' : p.name }
        : { id: null, name: '', type: 'free', buy: 2, free: 1, percent_off: '', is_active: true, products_count: 0 });
    errors.value = {};
    open.value = true;
}

async function run(action, message) {
    busy.value = true;
    try {
        await action();
        open.value = false;
        toast(message);
        await load();
    } catch (e) {
        errors.value = e.errors ?? {};
        toastError(e);
    } finally {
        busy.value = false;
    }
}
const body = (p, extra = {}) => ({ name: p.name, type: p.percent_off == null ? 'free' : 'percent', buy: p.buy, free: p.free, percent_off: p.percent_off, is_active: p.is_active, ...extra });
function save() {
    const free = form.type === 'free';
    const data = { name: form.name.trim() || suggested.value, type: form.type, buy: free ? form.buy : null, free: free ? form.free : null, percent_off: free ? null : form.percent_off, is_active: form.is_active };
    return run(async () => {
        if (form.id) await api.put(`admin/promotions/${form.id}`, data);
        else filling.value = await api.post('admin/promotions', data);
    }, form.id ? 'បានរក្សាទុក Promotion' : 'បានបង្កើត Promotion។ ឥឡូវជ្រើសប្រភេទ');
}
const toggle = (p) => run(() => api.put(`admin/promotions/${p.id}`, body(p, { is_active: !p.is_active })), p.is_active ? `បានបិទ «${p.name}»` : `បានបើក «${p.name}»`);
const remove = () => run(() => api.delete(`admin/promotions/${form.id}`), 'បានលុប Promotion');
</script>

<template>
    <div class="space-y-4">
        <div class="panel flex items-center justify-between gap-4 p-4">
            <p class="text-[15px] text-soft">បង្កើត Promotion រួចជ្រើសប្រភេទ ឬទំនិញដែលចូលរួម។ វាដំណើរការទាំងក្នុង POS និងលើ Website។</p>
            <button type="button" class="btn btn-dark shrink-0" @click="edit(null)"><Icon name="plus" />បង្កើត</button>
        </div>
        <p v-if="!list" class="py-16 text-center text-soft">កំពុងផ្ទុក…</p>
        <p v-else-if="!list.length" class="py-16 text-center text-soft">មិនទាន់មាន Promotion ទេ។ ចុច «បង្កើត» ដើម្បីចាប់ផ្ដើម</p>
        <ul v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <li v-for="p in list" :key="p.id" class="panel flex flex-col gap-3 p-4">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0" :class="!p.is_active && 'opacity-50'">
                        <PromoBadge :promo="p" class="inline-block max-w-full! text-base!" />
                        <p class="num mt-2 text-[15px]"><template v-if="p.name !== promoText(p)">{{ promoText(p) }} · </template>{{ p.products_count }} មុខ</p>
                    </div>
                    <button type="button" class="icon-btn" :aria-label="`កែ ${p.name}`" @click="edit(p)"><Icon name="edit" /></button>
                </div>
                <div class="mt-auto grid grid-cols-2 gap-2">
                    <button type="button" class="btn btn-line border-ink px-2" @click="filling = p">ជ្រើសប្រភេទ</button>
                    <RouterLink :to="{ name: 'products', query: { promotion: p.id } }" class="btn btn-line border-ink px-2">ជ្រើសទំនិញ</RouterLink>
                    <button type="button" role="switch" class="col-span-2 flex min-h-11 items-center justify-between gap-2 rounded-lg border border-line px-3 text-[15px] disabled:opacity-60" :aria-checked="p.is_active" :aria-label="`បើក ${p.name}`" :disabled="busy" @click="toggle(p)">
                        {{ p.is_active ? 'កំពុងបើក' : 'បានបិទ' }}
                        <SwitchMark :on="p.is_active" />
                    </button>
                </div>
            </li>
        </ul>

        <PromoCategories v-if="filling" :promotion="filling" @close="filling = null" @changed="load().catch(() => {})" />
        <Modal v-if="open" :title="form.id ? 'កែ Promotion' : 'បង្កើត Promotion'" @close="open = false">
            <form class="space-y-4" @submit.prevent="save">
                <div class="grid grid-cols-2 gap-2" role="radiogroup" aria-label="ប្រភេទ Promotion">
                    <label v-for="[key, text] in [['free', 'ទិញ … ថែម …'], ['percent', 'បញ្ចុះតម្លៃ %']]" :key="key" class="flex min-h-12 cursor-pointer items-center justify-center rounded-lg border px-2 text-[15px] font-medium has-focus-visible:outline-2" :class="form.type === key ? 'border-ink bg-ink text-white' : 'border-line'">
                        <input v-model="form.type" type="radio" :value="key" class="sr-only">{{ text }}
                    </label>
                </div>
                <div v-if="form.type === 'free'" class="grid grid-cols-2 gap-3">
                    <FormField v-slot="{ id }" label="ទិញ (ចំនួន)" :error="errors.buy"><input :id="id" v-model="form.buy" type="number" min="1" max="100" step="1" class="field num text-lg" required></FormField>
                    <FormField v-slot="{ id }" label="ថែម (ចំនួន)" :error="errors.free"><input :id="id" v-model="form.free" type="number" min="1" max="100" step="1" class="field num text-lg" required></FormField>
                </div>
                <FormField v-else v-slot="{ id }" label="បញ្ចុះ (%)" :error="errors.percent_off"><input :id="id" v-model="form.percent_off" type="number" min="1" max="99" step="0.5" class="field num text-lg" required></FormField>
                <FormField v-slot="{ id }" label="ឈ្មោះដែលបង្ហាញលើទំនិញ" :error="errors.name" hint="ឧ. ចូលឆ្នាំថ្មី។ ទុកទទេក៏បាន"><input :id="id" v-model="form.name" class="field" maxlength="60" :placeholder="suggested"></FormField>
                <div v-if="complete" class="rounded-lg bg-mist px-4 py-3">
                    <PromoBadge :promo="{ name: form.name.trim() || suggested }" class="inline-block max-w-full!" />
                    <p class="num mt-1.5 text-[15px] text-soft">{{ example }} បញ្ចុះតម្លៃ % របស់អតិថិជន មិនដកលើទំនិញនេះទេ។</p>
                </div>
                <div class="flex gap-2">
                    <button class="btn btn-dark flex-1" :disabled="busy">{{ busy ? 'កំពុងរក្សាទុក…' : form.id ? 'រក្សាទុក' : 'បង្កើត' }}</button>
                    <button v-if="form.id" type="button" class="btn btn-bad" :disabled="busy" @click="remove">លុប</button>
                </div>
                <p v-if="form.id && form.products_count" class="num text-sm text-soft">បើលុប ទំនិញ {{ form.products_count }} មុខ នៅដដែល ប៉ុន្តែលែងមាន Promotion នេះ។</p>
            </form>
        </Modal>
    </div>
</template>
