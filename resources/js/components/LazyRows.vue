<script setup>
import { computed, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue';

/**
 * A long list that draws only what is near the screen. The rest is empty space of the same height, so a list of
 * thousands needs no more memory than a short one. It stands directly in the element that scrolls.
 */
const props = defineProps({
    items: { type: Array, required: true }, // each with its id
    grid: { type: String, default: '' }, // the class of a grid, when there are several beside each other
    row: { type: Number, default: 250 }, // about how high one row is, until it has been seen
});
const ROWS = 6; // drawn and taken away together
const root = ref(null);
const probe = ref(null); // an empty grid, to see how many columns fit
const columns = ref(2);
const near = shallowRef(new Set([0, 1]));
const heights = new Map();

const parts = computed(() => {
    const size = ROWS * (props.grid ? columns.value : 1);
    return Array.from({ length: Math.ceil(props.items.length / size) }, (_, i) => props.items.slice(i * size, (i + 1) * size));
});
const space = (i) => `${heights.get(i) ?? Math.ceil(parts.value[i].length / (props.grid ? columns.value : 1)) * props.row}px`;

let observer;
let resized;
function look() {
    observer.disconnect();
    for (const part of root.value.children) if (part !== probe.value) observer.observe(part);
}
function measure() {
    const now = props.grid ? getComputedStyle(probe.value).gridTemplateColumns.split(' ').length : 1;
    heights.clear();
    columns.value = now;
}
onMounted(() => {
    observer = new IntersectionObserver((entries) => {
        const now = new Set(near.value);
        for (const { target, isIntersecting, boundingClientRect } of entries) {
            const i = Number(target.dataset.part);
            if (isIntersecting) now.add(i);
            else if (now.delete(i) && target.firstElementChild) heights.set(i, boundingClientRect.height);
        }
        near.value = now;
    }, { root: root.value.parentElement, rootMargin: '700px 0px' });
    resized = new ResizeObserver(measure);
    resized.observe(root.value.parentElement);
    measure();
    look();
});
// Another search or category: other heights.
watch(() => props.items.length, () => heights.clear());
watch([() => parts.value.length, columns], look, { flush: 'post' });
onBeforeUnmount(() => {
    observer.disconnect();
    resized.disconnect();
});
</script>

<template>
    <div ref="root">
        <div v-if="grid" ref="probe" :class="grid" aria-hidden="true" />
        <div v-for="(part, i) in parts" :key="i" :data-part="i" :class="grid && 'pb-3'" :style="near.has(i) ? undefined : { height: space(i) }">
            <div v-if="near.has(i)" :class="grid"><slot v-for="item in part" :key="item.id" :item="item" /></div>
        </div>
    </div>
</template>
