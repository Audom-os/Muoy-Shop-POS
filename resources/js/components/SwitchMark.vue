<script setup>
/** The picture of a switch. The button around it has the role and the state. */
defineProps({ on: { type: Boolean, required: true }, promo: Boolean }); // promo: red, like everything on a promotion
</script>

<template>
    <span class="relative h-6 w-10 shrink-0 rounded-full transition-colors" :class="!on ? 'bg-neutral-400' : promo ? 'bg-bad' : 'bg-ink'" aria-hidden="true"><span class="absolute top-0.5 left-0.5 size-5 rounded-full bg-white transition-transform" :class="on && 'translate-x-4'" /></span>
</template>
