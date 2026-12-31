<script setup>
import { computed, ref, watch } from 'vue';
import AccessoryArt from './AccessoryArt.vue';

/** Lists load a small copy of the photo (made by app/Support/Photo.php); `full` is for the product page. */
const props = defineProps({ full: Boolean, src: { type: String, default: null }, icon: { type: String, default: 'other' }, alt: { type: String, default: '' }, eager: Boolean });

const noThumb = ref(false);
watch(() => props.src, () => { noThumb.value = false; });
const file = computed(() => (props.full || noThumb.value ? props.src : props.src.replace(/^\/uploads\/products\/(.+)\.\w+$/, '/uploads/thumbs/$1.jpg')));
</script>

<template>
    <div class="relative flex aspect-square items-center justify-center overflow-hidden bg-mist">
        <img v-if="src" :src="file" :alt="alt" class="absolute inset-0 size-full object-cover" :loading="eager ? 'eager' : 'lazy'" decoding="async" @error="noThumb = true">
        <AccessoryArt v-else :icon="icon" class="w-1/2 text-ink" />
    </div>
</template>
