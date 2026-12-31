<script setup>
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import Icon from './Icon.vue';

const props = defineProps({ from: { type: Object, default: null }, label: { type: String, required: true } });
const place = defineModel({ type: Object, default: null }); // { lat, lng }
const box = ref(null);
const problem = ref('');
const finding = ref(false);
const SIEM_REAP = [13.3622, 103.8597];
let map;
let pin;
let home;

const six = (n) => Math.round(n * 1e6) / 1e6;
const put = ({ lat, lng }) => { problem.value = ''; place.value = { lat: six(lat), lng: six(lng) }; };
const mark = (html, size, anchor) => L.divIcon({ html, className: '', iconSize: size, iconAnchor: anchor });
const PIN = '<svg viewBox="0 0 32 42" width="32" height="42"><path d="M16 41C27 27 31 21 31 15.5a15 15 0 0 0-30 0C1 21 5 27 16 41z" fill="#c02a1f" stroke="#fff" stroke-width="1.5"/><circle cx="16" cy="15.5" r="5.5" fill="#fff"/></svg>';
const SHOP = '<span style="display:block;width:max-content;transform:translate(-50%,-50%);border:2px solid #fff;border-radius:999px;background:#0b0b0c;color:#fff;padding:1px 9px;font:500 13px/1.6 var(--font-sans)">ហាង</span>';

function draw() {
    if (!place.value) {
        pin?.remove();
        pin = null;
    } else if (pin) {
        pin.setLatLng(place.value);
    } else {
        pin = L.marker(place.value, { icon: mark(PIN, [32, 42], [16, 41]), draggable: true, zIndexOffset: 1000, alt: props.label }).addTo(map);
        pin.on('dragend', () => put(pin.getLatLng()));
    }
}

function showShop() {
    home?.remove();
    home = props.from && L.marker(props.from, { icon: mark(SHOP, [0, 0], [0, 0]), interactive: false, keyboard: false }).addTo(map);
}

onMounted(() => {
    map = L.map(box.value, { scrollWheelZoom: false }).setView(place.value ?? props.from ?? SIEM_REAP, place.value ? 16 : 14);
    map.attributionControl.setPrefix(false);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19, attribution: '© <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>',
    }).addTo(map);
    showShop();
    map.on('click', (e) => put(e.latlng));
    draw();
});
watch(place, draw);
watch(() => [props.from?.lat, props.from?.lng], showShop);
onBeforeUnmount(() => map?.remove());

function locate() {
    if (!navigator.geolocation) {
        problem.value = 'ទូរស័ព្ទនេះមិនប្រាប់ទីតាំងទេ។ សូមចុចលើផែនទី។';
        return;
    }
    finding.value = true;
    navigator.geolocation.getCurrentPosition(({ coords }) => {
        finding.value = false;
        if (!map?.getContainer().isConnected) return;
        const here = { lat: coords.latitude, lng: coords.longitude };
        put(here);
        map.setView(here, 17);
    }, () => {
        finding.value = false;
        problem.value = 'រកទីតាំងមិនឃើញ។ សូមបើក Location ឬចុចលើផែនទី។';
    }, { enableHighAccuracy: true, timeout: 12000, maximumAge: 60000 });
}
</script>

<template>
    <div>
        <div ref="box" role="application" :aria-label="label" class="isolate h-72 overflow-hidden rounded-lg border border-line [font:inherit]" />
        <button type="button" class="btn btn-line mt-2 w-full" :disabled="finding" @click="locate"><Icon name="pin" />{{ finding ? 'កំពុងរក…' : 'ប្រើទីតាំងខ្ញុំឥឡូវនេះ' }}</button>
        <p v-if="problem" class="mt-1 text-sm text-bad" role="alert">{{ problem }}</p>
    </div>
</template>
