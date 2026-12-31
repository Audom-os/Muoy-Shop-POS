<script setup>
/** Red is kept for promotions, so that they stand out from every other label. */
defineProps({ promo: { type: Object, required: true } });
</script>

<template><span class="max-w-[calc(100%-1rem)] truncate rounded bg-bad px-2 py-0.5 text-sm font-medium text-white">{{ promo.name }}</span></template>
