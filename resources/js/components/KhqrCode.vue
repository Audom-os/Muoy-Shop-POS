<script setup>
import { computed, ref, watch } from 'vue';
import { khr, toRiel, usd } from '../format';
import PaidIn from './PaidIn.vue';

/** The shop's KHQR card with the amount in it, in riel or in dollars. url: with a "?", without the bank and currency. */
const props = defineProps({ url: { type: String, required: true }, bank: { type: String, required: true }, total: { type: Number, required: true }, trouble: { type: String, default: 'បង្ហាញ QR មិនបាន។ សូមប្រើ QR លើតុ ឬសាកម្ដងទៀត។' } });
const inRiel = defineModel('riel', { type: Boolean, required: true });

// Less than 100 riel cannot be asked for in riel.
const hasRiel = computed(() => toRiel(props.total) > 0);
watch(hasRiel, (has) => { if (!has) inRiel.value = false; }, { immediate: true });

const src = computed(() => `${props.url}&bank=${props.bank}&currency=${inRiel.value && hasRiel.value ? '116' : '840'}`);
const size = computed(() => (props.bank === 'acleda' ? [918, 1242] : [907, 1280])); // see KhqrCard
const failed = ref(false);
const loading = ref(true);
watch(src, () => { failed.value = false; loading.value = true; });
</script>

<template>
    <div>
        <PaidIn v-if="hasRiel" v-model="inRiel" class="mx-auto mb-2 max-w-80" />
        <p v-if="failed" class="rounded-lg bg-bad-bg px-3 py-2 text-[15px] text-bad" role="alert">{{ trouble }}</p>
        <!-- Never an old code under a new choice: the picture is hidden until the right one is there. -->
        <div v-else class="mx-auto max-w-80 border border-line bg-mist">
            <img :key="src" :src="src" :alt="`KHQR ${inRiel ? khr(total) : usd(total)}`" :width="size[0]" :height="size[1]" class="h-auto w-full transition-opacity" :class="loading && 'opacity-0'" @load="loading = false" @error="failed = true">
        </div>
        <slot :src="src" />
    </div>
</template>
