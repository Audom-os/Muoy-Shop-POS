<script setup>
import { onMounted, ref } from 'vue';
import Icon from './Icon.vue';

defineProps({ title: { type: String, required: true }, wide: { type: Boolean, default: false }, sheet: Boolean }); // sheet: at the bottom of a phone, near the thumb
const emit = defineEmits(['close']);
const dialog = ref(null);

// The native dialog handles focus trapping and the Escape key.
onMounted(() => dialog.value.showModal());
</script>

<template>
    <dialog ref="dialog" class="m-auto rounded-xl bg-white p-0 text-ink backdrop:bg-black/50" :class="[wide ? 'w-[min(52rem,calc(100vw-2rem))]' : 'w-[min(30rem,calc(100vw-2rem))]', sheet && 'max-sm:mb-0 max-sm:w-full max-sm:max-w-none max-sm:rounded-b-none']" @close="emit('close')" @mousedown.self="dialog.close()">
        <div class="flex items-center justify-between border-b border-line py-2 pr-2 pl-5">
            <h2 class="text-lg">{{ title }}</h2>
            <button type="button" class="icon-btn" aria-label="បិទ" @click="dialog.close()"><Icon name="close" /></button>
        </div>
        <div class="p-5"><slot /></div>
    </dialog>
</template>
