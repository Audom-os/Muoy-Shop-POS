<script setup>
import { reactive, ref } from 'vue';
import { useRoute } from 'vue-router';
import ExpenseDialog from '../../components/ExpenseDialog.vue';
import ExpenseList from '../../components/ExpenseList.vue';
import Icon from '../../components/Icon.vue';
import Pager from '../../components/Pager.vue';
import PeriodPicker from '../../components/PeriodPicker.vue';
import { isoDay, khr, usd } from '../../format';
import { usePage } from '../../usePage';

const { query } = useRoute();
const today = isoDay();
const filters = reactive({ from: query.from ?? `${today.slice(0, 8)}01`, to: query.to ?? today });
const { page, loading, load, reload } = usePage('admin/expenses', filters);
const open = ref(null); // { expense } while the window is open; without one it is new
</script>

<template>
    <div class="space-y-4">
        <PeriodPicker v-model:from="filters.from" v-model:to="filters.to" first="ខែនេះ" />
        <section class="panel flex flex-wrap items-center justify-between gap-3 p-5">
            <div>
                <p class="text-soft">ចំណាយសរុប</p>
                <p class="num text-3xl leading-normal font-bold">{{ page ? usd(page.sum) : '…' }}</p>
                <p v-if="page" class="num text-[15px] text-soft">{{ khr(page.sum) }}</p>
            </div>
            <button type="button" class="btn btn-dark max-sm:w-full" @click="open = {}"><Icon name="plus" />បន្ថែមចំណាយ</button>
        </section>
        <p v-if="!page" class="py-16 text-center text-soft">{{ loading ? 'កំពុងផ្ទុក…' : 'មិនអាចផ្ទុកបានទេ' }}</p>
        <p v-else-if="!page.data.length" class="py-16 text-center text-soft">គ្មានចំណាយក្នុងរយៈពេលនេះទេ</p>
        <section v-else class="panel overflow-hidden" :class="loading && 'opacity-60'"><ExpenseList :rows="page.data" @open="open = { expense: $event }" /></section>
        <Pager :page="page" @go="load" />
        <ExpenseDialog v-if="open" :expense="open.expense" @close="open = null" @saved="reload" />
    </div>
</template>
