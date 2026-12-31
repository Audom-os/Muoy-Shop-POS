<script setup>
import { ref } from 'vue';
import { dateTime, usd } from '../format';
import { draftTotal, drafts, dropDraft } from '../posCart';
import Icon from './Icon.vue';

defineEmits(['pick']);
const asking = ref(null); // the draft whose bin was tapped once
const pieces = (draft) => draft.items.reduce((n, i) => n + i.quantity, 0);

function remove(draft) {
    if (asking.value === draft.id) dropDraft(draft);
    else asking.value = draft.id;
}
</script>

<template>
    <ul class="divide-y divide-line">
        <li v-for="d in drafts" :key="d.id" class="flex items-center">
            <button type="button" class="min-w-0 flex-1 px-4 py-3 text-left hover:bg-mist" @click="$emit('pick', d)">
                <span class="flex items-baseline justify-between gap-3"><span class="truncate font-medium">{{ d.customer?.name ?? 'អតិថិជនទូទៅ' }}</span><b class="num">{{ usd(draftTotal(d)) }}</b></span>
                <span class="block truncate text-[15px] text-soft">{{ d.items.map((i) => i.name).join(', ') }}</span>
                <span class="num block text-sm text-soft">{{ dateTime(d.at) }} · ចំនួន {{ pieces(d) }}</span>
            </button>
            <button type="button" class="mr-2" :class="asking === d.id ? 'btn btn-bad px-3' : 'icon-btn'" :aria-label="asking === d.id ? 'បញ្ជាក់ថាលុប Draft នេះ' : 'លុប Draft នេះ'" @click="remove(d)" @blur="asking = null"><Icon name="trash" /><span v-if="asking === d.id">លុប?</span></button>
        </li>
    </ul>
</template>
