<script setup>
import { NavigationControl } from 'maplibre-gl';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { createMap, shopMarker, SIEM_REAP } from '../map';
import Icon from './Icon.vue';
import MapPin from './MapPin.vue';

/** Like a taxi app: the pin stays in the middle and the map moves under it. */
const props = defineProps({ title: { type: String, required: true }, place: { type: Object, default: null }, from: { type: Object, default: null } });
const emit = defineEmits(['pick', 'close']);

const six = (n) => Math.round(n * 1e6) / 1e6;
const start = props.place ?? props.from ?? SIEM_REAP;
const here = ref({ lat: six(start.lat), lng: six(start.lng) });
// Where the map happens to open is not a choice yet.
const chosen = computed(() => Boolean(props.place) || here.value.lat !== six(start.lat) || here.value.lng !== six(start.lng));
const dialog = ref(null);
const box = ref(null);
const moving = ref(false);
const finding = ref(false);
const problem = ref('');
let map;

onMounted(async () => {
    dialog.value.showModal();
    try {
        map = await createMap(box.value, start, { zoom: props.place ? 17 : 15 });
    } catch {
        problem.value = 'ផែនទីបើកមិនបាន។ សូមពិនិត្យ Internet រួចសាកម្ដងទៀត។';
        return;
    }
    if (!map) return;
    map.addControl(new NavigationControl({ showCompass: false }), 'top-right');
    if (props.from) shopMarker(map, props.from);
    map.on('movestart', () => { moving.value = true; });
    map.on('moveend', () => {
        moving.value = false;
        const { lat, lng } = map.getCenter();
        here.value = { lat: six(lat), lng: six(lng) };
    });
    map.on('click', (e) => map.easeTo({ center: e.lngLat }));
});
onBeforeUnmount(() => map?.remove());

function locate() {
    if (!navigator.geolocation) {
        problem.value = 'ឧបករណ៍នេះមិនប្រាប់ទីតាំងទេ។ សូមរំកិលផែនទី។';
        return;
    }
    finding.value = true;
    problem.value = '';
    navigator.geolocation.getCurrentPosition(({ coords }) => {
        finding.value = false;
        map?.jumpTo({ center: [coords.longitude, coords.latitude], zoom: 17 });
    }, () => {
        finding.value = false;
        problem.value = 'រកទីតាំងមិនឃើញ។ សូមបើក Location ឬរំកិលផែនទី។';
    }, { enableHighAccuracy: true, timeout: 12000, maximumAge: 60000 });
}

function pick() {
    emit('pick', here.value);
    dialog.value.close();
}
</script>

<template>
    <dialog ref="dialog" class="m-0 h-dvh max-h-none w-screen max-w-none overflow-hidden bg-white p-0 text-ink backdrop:bg-black/50 sm:m-auto sm:h-[min(46rem,92dvh)] sm:w-[min(54rem,94vw)] sm:rounded-xl" @close="emit('close')" @mousedown.self="dialog.close()">
        <div class="flex h-full flex-col">
            <div class="flex items-center justify-between py-2 pr-2 pl-5">
                <h2 class="text-lg">{{ title }}</h2>
                <button type="button" class="icon-btn" aria-label="បិទ" @click="dialog.close()"><Icon name="close" /></button>
            </div>
            <div class="relative min-h-0 flex-1 bg-mist">
                <div ref="box" class="absolute! inset-0" />
                <MapPin :lifted="moving" />
                <button type="button" class="btn absolute right-3 bottom-12 rounded-full bg-white shadow-md hover:bg-mist" :disabled="finding" @click="locate"><Icon name="target" />{{ finding ? 'កំពុងរក…' : 'ទីតាំងខ្ញុំ' }}</button>
                <p v-if="problem" class="absolute inset-x-3 top-3 mr-12 rounded-lg bg-white px-3 py-2 text-[15px] text-bad shadow-md" role="alert">{{ problem }}</p>
            </div>
            <div class="space-y-3 p-4 pb-[max(1rem,env(safe-area-inset-bottom))] sm:px-5">
                <slot v-if="chosen" :place="here" />
                <p v-else class="text-center text-[15px] text-soft">រំកិលផែនទី ឱ្យម្ជុលនៅចំកន្លែង</p>
                <button type="button" class="btn btn-dark min-h-13 w-full text-lg" :disabled="!chosen || moving" @click="pick"><Icon name="check" />យកទីតាំងនេះ</button>
            </div>
        </div>
    </dialog>
</template>
