<script setup>
/** Riel or dollars: what the customer pays with. */
const riel = defineModel({ type: Boolean, required: true });
</script>

<template>
    <div class="grid grid-cols-2 gap-2" role="group" aria-label="បង់ជារៀល ឬដុល្លារ">
        <button v-for="[value, text] in [[true, '៛ រៀល'], [false, '$ ដុល្លារ']]" :key="text" type="button" class="btn px-2" :class="riel === value ? 'btn-dark' : 'btn-line'" :aria-pressed="riel === value" @click="riel = value">{{ text }}</button>
    </div>
</template>
