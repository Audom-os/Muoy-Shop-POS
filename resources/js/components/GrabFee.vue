<script setup>
import { usd } from '../format';
import { MAX_KM } from '../grab';

defineProps({ quote: { type: Object, required: true } }); // from grabQuote()
</script>

<template>
    <p v-if="quote.tooFar" class="rounded-lg bg-bad-bg px-3 py-2 text-[15px] text-bad" role="alert">ចម្ងាយ {{ quote.km }} km ឆ្ងាយពេកសម្រាប់ Grab (អតិបរមា {{ MAX_KM }} km)។ សូមជ្រើស «តាមខេត្ត»។</p>
    <dl v-else class="num flex items-center justify-between gap-4 rounded-lg bg-mist px-4 py-3" aria-live="polite">
        <div><dt class="text-sm text-soft">ចម្ងាយពីហាង</dt><dd class="font-medium">≈ {{ quote.km }} km</dd></div>
        <div class="text-right"><dt class="text-sm text-soft">ថ្លៃ Grab</dt><dd><b class="text-lg">{{ usd(quote.usd) }}</b> <span class="text-soft">· {{ quote.riel.toLocaleString('en-US') }} ៛</span></dd></div>
    </dl>
</template>
