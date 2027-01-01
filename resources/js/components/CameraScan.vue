<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { openReader, readCode } from '../barcode';
import { toastError } from '../store';
import Icon from './Icon.vue';
import Modal from './Modal.vue';

/** Reads barcodes with the camera of the phone until it is closed. take(code): what to do with one; false when nobody knows it. */
const props = defineProps({ take: { type: Function, required: true } });
const emit = defineEmits(['close']);
const video = ref(null);
const state = ref('opening'); // opening, on, or photo: without a camera in the page a photo does too
const flash = ref(''); // ok or no, for a moment after a code
const torch = ref(null); // null: this camera has no light
const busy = ref(false);

const WIDE = 0.86, HIGH = 0.64; // the frame, as part of what is shown
const AGAIN = 3000; // a code counts once more when it was out of sight for this long
let stream = null, timer = null, closed = false;
const seen = new Map();

const sound = window.AudioContext ? new AudioContext() : null;
function beep(ok) {
    navigator.vibrate?.(ok ? 60 : [60, 60, 60]);
    if (!sound) return;
    sound.resume().catch(() => {});
    const [tone, loud] = [sound.createOscillator(), sound.createGain()];
    tone.frequency.value = ok ? 1800 : 300;
    loud.gain.value = 0.15;
    tone.connect(loud).connect(sound.destination);
    tone.start();
    tone.stop(sound.currentTime + (ok ? 0.1 : 0.3));
}

async function got(code) {
    const now = Date.now(), before = seen.get(code) ?? 0;
    seen.set(code, now);
    if (now - before < AGAIN) return;
    const ok = await props.take(code);
    seen.set(code, Date.now());
    beep(ok);
    flash.value = ok ? 'ok' : 'no';
    setTimeout(() => { flash.value = ''; }, 450);
}

async function look() {
    const v = video.value;
    if (closed || !stream || !v) return;
    if (v.videoWidth && !v.paused) {
        try {
            // The video fills its box, so its edges are cut off. Only what is inside the frame counts.
            const scale = Math.max(v.clientWidth / v.videoWidth, v.clientHeight / v.videoHeight);
            const width = (v.clientWidth / scale) * WIDE, height = (v.clientHeight / scale) * HIGH;
            const code = await readCode(v, { x: (v.videoWidth - width) / 2, y: (v.videoHeight - height) / 2, width, height });
            if (code && !closed) await got(code);
        } catch (e) {
            toastError(e);
        }
    }
    timer = setTimeout(look, 80);
}

function shut() {
    clearTimeout(timer);
    stream?.getTracks().forEach((track) => track.stop());
    stream = null;
}
let starting = false;
async function start() {
    if (starting || stream || closed) return;
    starting = true;
    try {
        const next = await navigator.mediaDevices.getUserMedia({ audio: false, video: { facingMode: { ideal: 'environment' }, width: { ideal: 1920 }, height: { ideal: 1080 } } });
        if (closed || document.hidden) return next.getTracks().forEach((track) => track.stop());
        stream = next;
        const [track] = stream.getVideoTracks(), can = track.getCapabilities?.() ?? {};
        if (can.focusMode?.includes('continuous')) track.applyConstraints({ advanced: [{ focusMode: 'continuous' }] }).catch(() => {});
        torch.value = can.torch ? false : null;
        video.value.srcObject = stream;
        await video.value.play();
        state.value = 'on';
        look();
    } catch {
        shut();
        if (!closed) state.value = 'photo'; // not allowed, used by another app, or an app from before this
    } finally {
        starting = false;
    }
}
function light() {
    const on = !torch.value;
    stream?.getVideoTracks()[0].applyConstraints({ advanced: [{ torch: on }] }).then(() => { torch.value = on; }).catch(() => { torch.value = null; });
}
async function photo(e) {
    const [file] = e.target.files;
    e.target.value = '';
    if (!file) return;
    busy.value = true;
    try {
        const picture = await createImageBitmap(file);
        const all = { x: 0, y: 0, width: picture.width, height: picture.height };
        const code = await readCode(picture, all, 1600) || await readCode(picture, all, 800);
        picture.close();
        if (!code) throw new Error('មើល barcode មិនច្បាស់។ សូមថតជិតជាងនេះបន្តិច។');
        seen.clear();
        await got(code);
    } catch (error) {
        toastError(error);
    } finally {
        busy.value = false;
    }
}

// The camera is off while the phone shows something else.
const turn = () => { if (document.hidden) shut(); else if (state.value !== 'photo') start(); };
onMounted(() => {
    openReader().then(() => { if (!closed) start(); }, () => { toastError(new Error('បើកការស្កេនមិនបាន។ សូមពិនិត្យអ៊ីនធឺណិត។')); emit('close'); });
    document.addEventListener('visibilitychange', turn);
});
onBeforeUnmount(() => {
    closed = true;
    shut();
    sound?.close().catch(() => {});
    document.removeEventListener('visibilitychange', turn);
});
</script>

<template>
    <Modal title="ស្កេនដោយកាមេរ៉ា" sheet @close="emit('close')">
        <div v-if="state !== 'photo'" class="relative -mx-5 -mt-5 aspect-4/3 max-h-[55dvh] w-[calc(100%+2.5rem)] overflow-hidden bg-black">
            <video ref="video" class="size-full object-cover" playsinline muted />
            <p v-if="state === 'opening'" class="absolute inset-0 grid place-items-center text-white">កំពុងបើកកាមេរ៉ា…</p>
            <div v-else class="pointer-events-none absolute inset-0 m-auto rounded-xl border-4 shadow-[0_0_0_100vmax_rgb(0_0_0/0.45)] transition-colors" :class="flash === 'ok' ? 'border-good bg-good/30' : flash === 'no' ? 'border-bad bg-bad/30' : 'border-white'" :style="{ width: `${WIDE * 100}%`, height: `${HIGH * 100}%` }" />
            <button v-if="state === 'on' && torch !== null" type="button" class="absolute right-3 bottom-2 min-h-11 rounded-lg px-4 text-[15px] font-medium" :class="torch ? 'bg-white text-ink' : 'bg-black/60 text-white'" :aria-pressed="torch" @click="light">ភ្លើង</button>
        </div>
        <div v-else class="space-y-3">
            <p class="text-[15px]">បើកកាមេរ៉ាផ្ទាល់មិនបាន។ សូមអនុញ្ញាត Camera រួចសាកម្ដងទៀត ឬថតរូប barcode ម្ដងមួយ។</p>
            <label class="btn btn-dark min-h-14 w-full cursor-pointer" :class="busy && 'pointer-events-none opacity-60'"><Icon name="image" />{{ busy ? 'កំពុងមើល…' : 'ថតរូប barcode' }}<input type="file" accept="image/*" capture="environment" class="sr-only" @change="photo"></label>
            <button type="button" class="btn btn-line w-full" @click="state = 'opening'; $nextTick(start)">បើកកាមេរ៉ាម្ដងទៀត</button>
        </div>
        <div class="min-h-32 pt-4" aria-live="polite"><slot><p class="text-center text-soft">ដាក់ barcode ឬ QR ក្នុងប្រអប់</p></slot></div>
        <button type="button" class="btn btn-dark mt-4 w-full" @click="emit('close')">រួចរាល់</button>
    </Modal>
</template>
