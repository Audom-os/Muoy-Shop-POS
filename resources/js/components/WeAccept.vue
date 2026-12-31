<script setup>
import { computed } from 'vue';
import { PAYWAY, paywayMethods } from '../payway';

const logos = computed(() => paywayMethods.value.flatMap((k) => PAYWAY[k].chips));
</script>

<template>
    <div v-if="logos.length" class="flex flex-wrap items-center gap-x-2.5 gap-y-2 text-white">
        <span>We accept:</span>
        <ul class="flex flex-wrap gap-1">
            <li v-for="[file, name] in logos" :key="file"><img :src="`/images/pay/chip-${file}.png`" :alt="name" class="h-6 w-auto"></li>
        </ul>
    </div>
</template>
