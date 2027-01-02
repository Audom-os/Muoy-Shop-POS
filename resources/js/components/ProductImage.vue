<script setup>
import { computed, ref, watch } from 'vue';
import AccessoryArt from './AccessoryArt.vue';

/** Lists load a small copy of the photo (made by app/Support/Photo.php), the shop's own pages an even smaller one; `full` is for the product page. */
const props = defineProps({ full: Boolean, src: { type: String, default: null }, icon: { type: String, default: 'other' }, alt: { type: String, default: '' }, eager: Boolean });

const folder = location.pathname.startsWith('/admin') ? 'small' : 'thumbs'; // a till shows hundreds of them in a day
const noThumb = ref(false);
const missing = ref(false); // without Internet a photo never seen on this device
watch(() => props.src, () => { noThumb.value = missing.value = false; });
function failed() {
    if (noThumb.value || props.full) missing.value = true;
    else noThumb.value = true;
}
const file = computed(() => (props.full || noThumb.value ? props.src : props.src.replace(/^\/uploads\/products\/(.+)\.\w+$/, `/uploads/${folder}/$1.jpg`)));
</script>

<template>
    <div class="relative flex aspect-square items-center justify-center overflow-hidden bg-mist">
        <img v-if="src && !missing" :src="file" :alt="alt" class="absolute inset-0 size-full object-cover" :loading="eager ? 'eager' : 'lazy'" decoding="async" @error="failed">
        <AccessoryArt v-else :icon="icon" class="w-1/2 text-ink" />
    </div>
</template>
