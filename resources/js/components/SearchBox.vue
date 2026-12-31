<script setup>
import { ref } from 'vue';
import Icon from './Icon.vue';

defineOptions({ inheritAttrs: false });
defineProps({ modelValue: { type: String, default: '' } });
defineEmits(['update:modelValue']);
const box = ref(null);
defineExpose({ focus: () => box.value.focus() });
</script>

<template>
    <div class="relative">
        <Icon name="search" class="pointer-events-none absolute top-3 left-3 text-soft" />
        <!-- Not v-model: that waits until a phone keyboard has finished the word, and results should follow every letter. -->
        <input ref="box" type="search" class="field pl-10" autocomplete="off" enterkeyhint="search" v-bind="$attrs" :value="modelValue" @input="$emit('update:modelValue', $event.target.value)">
    </div>
</template>
