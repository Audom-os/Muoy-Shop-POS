<script setup>
import { ref } from 'vue';
import api from '../api';
import { toastError } from '../store';
import Icon from './Icon.vue';

/** The photos of one product. They are uploaded at once; the list of paths is changed in place. */
const props = defineProps({ images: { type: Array, required: true }, max: { type: Number, default: 6 } });
const emit = defineEmits(['uploading']); // how many started, or -1 for each one that is done
const uploading = ref(0);
function count(by) {
    uploading.value += by;
    emit('uploading', by);
}

/** Phone photos are huge: shrink to 1400px before sending. */
async function shrink(file) {
    const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
    const ratio = Math.min(1, 1400 / Math.max(bitmap.width, bitmap.height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(bitmap.width * ratio);
    canvas.height = Math.round(bitmap.height * ratio);
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#fff';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    return new Promise((resolve, reject) => canvas.toBlob((b) => (b ? resolve(b) : reject(new Error())), 'image/jpeg', 0.86));
}

async function pick(event) {
    const files = [...event.target.files].slice(0, props.max - props.images.length);
    event.target.value = '';
    count(files.length);
    for (const file of files) {
        try {
            const blob = await shrink(file).catch(() => { throw new Error(`មិនអាចបើករូប «${file.name}» បានទេ`); });
            const data = new FormData();
            data.append('image', blob, 'photo.jpg');
            props.images.push((await api.post('admin/uploads', data)).path);
        } catch (e) {
            toastError(e);
        } finally {
            count(-1);
        }
    }
}

const makeFirst = (index) => props.images.unshift(...props.images.splice(index, 1));
</script>

<template>
    <div class="grid grid-cols-3 gap-3 sm:grid-cols-4">
        <div v-for="(img, i) in images" :key="img" class="relative">
            <img :src="img" :alt="`រូបទី ${i + 1}`" class="aspect-square w-full rounded-lg border border-line object-cover">
            <button type="button" class="absolute top-1.5 right-1.5 flex size-8 items-center justify-center rounded-lg bg-white shadow" :aria-label="`លុបរូបទី ${i + 1}`" @click="images.splice(i, 1)"><Icon name="close" class="size-4" /></button>
            <span v-if="i === 0" class="mt-1 block text-center text-sm font-medium">រូបមេ</span>
            <button v-else type="button" class="mt-1 block w-full text-center text-sm underline underline-offset-4" @click="makeFirst(i)">ដាក់ជារូបមេ</button>
        </div>
        <label v-if="images.length + uploading < max" class="flex aspect-square cursor-pointer flex-col items-center justify-center gap-1 rounded-lg border border-dashed border-neutral-400 text-[15px] text-soft hover:border-ink hover:text-ink has-focus-visible:outline-2">
            <Icon name="image" />{{ uploading ? 'កំពុងបញ្ចូល…' : 'បន្ថែមរូប' }}
            <input type="file" accept="image/jpeg,image/png,image/webp" multiple class="sr-only" @change="pick">
        </label>
    </div>
</template>
