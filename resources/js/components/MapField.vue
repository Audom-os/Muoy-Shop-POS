<script setup>
import { defineAsyncComponent, ref } from 'vue';
import Icon from './Icon.vue';

// The map is big, so it only loads for those who open it.
const MapDialog = defineAsyncComponent(() => import('./MapDialog.vue'));
const MapPreview = defineAsyncComponent(() => import('./MapPreview.vue'));

defineProps({ title: { type: String, required: true }, from: { type: Object, default: null } });
const place = defineModel({ type: Object, default: null }); // { lat, lng }
const open = ref(false);
</script>

<template>
    <div>
        <button v-if="!place" type="button" class="flex w-full items-center gap-4 rounded-lg border border-neutral-400 px-4 py-4 text-left hover:border-ink" @click="open = true">
            <span class="flex size-11 shrink-0 items-center justify-center rounded-full bg-ink text-white"><Icon name="pin" /></span>
            <span class="min-w-0 flex-1 font-medium">ជ្រើសទីតាំងលើផែនទី</span>
            <Icon name="next" />
        </button>
        <div v-else class="relative overflow-hidden rounded-lg border border-line">
            <MapPreview :place="place" class="h-44" />
            <button type="button" class="absolute inset-0 focus-visible:-outline-offset-4" :aria-label="`${title}៖ ប្ដូរទីតាំង`" @click="open = true"><span class="btn btn-line absolute top-2 right-2 shadow-sm" aria-hidden="true"><Icon name="edit" />ប្ដូរ</span></button>
        </div>
        <MapDialog v-if="open" :title="title" :place="place" :from="from" @pick="place = $event" @close="open = false"><template #default="{ place: at }"><slot :place="at" /></template></MapDialog>
    </div>
</template>
