<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { createMap } from '../map';
import MapPin from './MapPin.vue';

const props = defineProps({ place: { type: Object, required: true } });
const box = ref(null);
let map;

// Without a map the box stays grey, and the place is still chosen.
onMounted(async () => { map = await createMap(box.value, props.place, { zoom: 16, interactive: false }).catch(() => null); });
watch(() => props.place, (place) => map?.jumpTo({ center: place }));
onBeforeUnmount(() => map?.remove());
</script>

<template>
    <div class="relative bg-mist [&_.maplibregl-ctrl-attrib]:text-[10px]"><div ref="box" class="absolute! inset-0" /><MapPin /></div>
</template>
