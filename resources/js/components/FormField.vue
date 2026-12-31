<script setup>
import { useId } from 'vue';

defineProps({ label: { type: String, required: true }, error: { type: String, default: '' }, hint: { type: String, default: '' } });
const id = useId();
</script>

<template>
    <div>
        <label :for="id" class="label">{{ label }}</label>
        <slot :id="id" />
        <p v-if="error" class="mt-1 text-sm text-bad">{{ error }}</p>
        <p v-else-if="hint" class="mt-1 text-sm text-soft">{{ hint }}</p>
    </div>
</template>
