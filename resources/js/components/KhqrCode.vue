<script setup>
import { computed, ref, watch } from 'vue';
import { khr, usd } from '../format';
import { shop } from '../store';

/** The shop's KHQR card with the amount in it, in riel or in dollars. url: with a "?", without the currency. */
const props = defineProps({ url: { type: String, required: true }, total: { type: Number, required: true } });

const currency = ref(shop.settings.khqr_currency);
const src = computed(() => `${props.url}&currency=${currency.value}`);
const failed = ref(false);
const loading = ref(true);
watch(src, () => { failed.value = false; loading.value = true; });
</script>

<template>
    <div>
        <div class="mx-auto mb-2 grid max-w-80 grid-cols-2 gap-2" role="group" aria-label="រូបិយប័ណ្ណក្នុង QR">
            <button v-for="[code, text] in [['116', '៛ រៀល'], ['840', '$ ដុល្លារ']]" :key="code" type="button" class="btn px-2" :class="currency === code ? 'btn-dark' : 'btn-line'" :aria-pressed="currency === code" @click="currency = code">{{ text }}</button>
        </div>
        <p v-if="failed" class="rounded-lg bg-bad-bg px-3 py-2 text-[15px] text-bad" role="alert">បង្ហាញ QR មិនបាន។ សូមប្រើ QR លើតុ ឬសាកម្ដងទៀត។</p>
        <!-- Never an old code under a new choice: the picture is hidden until the right one is there. -->
        <div v-else class="mx-auto max-w-80 border border-line bg-mist">
            <img :key="src" :src="src" :alt="`KHQR ${currency === '116' ? khr(total) : usd(total)}`" width="907" height="1280" class="h-auto w-full transition-opacity" :class="loading && 'opacity-0'" @load="loading = false" @error="failed = true">
        </div>
        <slot :src="src" />
    </div>
</template>
