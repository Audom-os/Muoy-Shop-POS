<script setup>
import { computed, ref } from 'vue';
import Icon from './Icon.vue';

defineOptions({ inheritAttrs: false });
const props = defineProps({ modelValue: { type: String, default: '' }, camera: Boolean });
defineEmits(['update:modelValue', 'camera']);
/** On a phone or tablet, which has a camera at its back. Once something is typed the browser's own cross is there. */
const scans = computed(() => props.camera && matchMedia('(any-pointer: coarse)').matches);
const box = ref(null);
defineExpose({ focus: () => box.value.focus() });
</script>

<template>
    <div class="relative">
        <Icon name="search" class="pointer-events-none absolute top-3 left-3 text-soft" />
        <!-- Not v-model: that waits until a phone keyboard has finished the word, and results should follow every letter. -->
        <input ref="box" type="search" class="field pl-10" :class="scans && 'pr-12'" autocomplete="off" enterkeyhint="search" v-bind="$attrs" :value="modelValue" @input="$emit('update:modelValue', $event.target.value)">
        <button v-if="scans" type="button" class="absolute inset-y-0 right-0 grid w-12 place-items-center rounded-r-lg text-ink" aria-label="ស្កេនដោយកាមេរ៉ា" @click="$emit('camera')"><Icon name="scan" /></button>
    </div>
</template>
