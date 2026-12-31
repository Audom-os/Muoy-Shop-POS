<script setup>
defineProps({ page: { type: Object, default: null } });
defineEmits(['go']);
</script>

<template>
    <nav v-if="page && page.last_page > 1" class="flex items-center justify-center gap-4 py-4" aria-label="ទំព័រ">
        <button type="button" class="btn btn-line" :disabled="page.current_page <= 1" @click="$emit('go', page.current_page - 1)">មុន</button>
        <span class="num text-[15px]">{{ page.current_page }} / {{ page.last_page }}</span>
        <button type="button" class="btn btn-line" :disabled="page.current_page >= page.last_page" @click="$emit('go', page.current_page + 1)">បន្ទាប់</button>
    </nav>
</template>
