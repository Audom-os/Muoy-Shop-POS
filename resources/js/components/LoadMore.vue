<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

/** Asks for the next page just before the end of a scrolling list is reached. */
const props = defineProps({ page: { type: Object, default: null }, loading: Boolean });
const emit = defineEmits(['more']);
const end = ref(null);
let observer;

// Watching again after every page also covers a screen too tall for one page to fill.
function look() {
    observer.disconnect();
    if (end.value) observer.observe(end.value);
}
onMounted(() => {
    observer = new IntersectionObserver(([entry]) => { if (entry.isIntersecting) emit('more'); }, { root: end.value.parentElement, rootMargin: '800px' });
    look();
});
watch(() => props.page, look, { flush: 'post' });
onBeforeUnmount(() => observer.disconnect());
</script>

<template>
    <div ref="end" class="min-h-px text-center">
        <button v-if="page && page.current_page < page.last_page" type="button" class="btn btn-line my-4" :disabled="loading" @click="$emit('more')">{{ loading ? 'កំពុងផ្ទុក…' : 'បង្ហាញទៀត' }}</button>
    </div>
</template>
