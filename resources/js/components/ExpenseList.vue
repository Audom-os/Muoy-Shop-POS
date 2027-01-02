<script setup>
import { riel, shortDay, usd } from '../format';
import { may } from '../store';

/** What was spent, one line each. Who may write expenses down opens one by pressing it. */
defineProps({ rows: { type: Array, required: true } });
defineEmits(['open']);
</script>

<template>
    <ul class="divide-y divide-line">
        <li v-for="e in rows" :key="e.id">
            <component :is="may('expenses') ? 'button' : 'div'" :type="may('expenses') ? 'button' : undefined" class="flex w-full items-start gap-4 px-5 py-3 text-left" :class="may('expenses') && 'hover:bg-mist'" @click="may('expenses') && $emit('open', e)">
                <span class="min-w-0 flex-1">
                    <span class="block wrap-break-word whitespace-pre-line" :class="!e.note && 'text-soft'">{{ e.note || 'គ្មាន Note' }}</span>
                    <span class="num block text-sm text-soft">{{ shortDay(e.spent_on) }}/{{ e.spent_on.slice(0, 4) }}<template v-if="e.user"> · {{ e.user.name }}</template></span>
                </span>
                <span class="num shrink-0 text-right"><b class="block">-{{ usd(e.amount) }}</b><span v-if="e.riel" class="block text-sm text-soft">{{ riel(e.riel) }}</span></span>
            </component>
        </li>
    </ul>
</template>
