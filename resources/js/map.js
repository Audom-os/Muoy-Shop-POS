import { Map as MapLibre, Marker } from 'maplibre-gl';
import 'maplibre-gl/dist/maplibre-gl.css';

export const SIEM_REAP = { lat: 13.3622, lng: 103.8597 };
const CAMBODIA = [[102, 9], [108, 15]];

// OpenFreeMap: free for shops too, no key. The library cannot join Khmer letters, so names are shown in Latin letters.
let style;
function loadStyle() {
    style ??= fetch('https://tiles.openfreemap.org/styles/bright').then((r) => (r.ok ? r.json() : Promise.reject(new Error('map')))).then((s) => {
        s.layers.forEach((layer) => {
            if (JSON.stringify(layer.layout?.['text-field'] ?? '').includes('name')) layer.layout['text-field'] = ['coalesce', ['get', 'name:en'], ['get', 'name:latin'], ''];
        });
        return s;
    }).catch((e) => { style = null; throw e; });
    return style;
}

/** Always seen from straight above, north up. Rejects when the map cannot load. */
export async function createMap(container, center, options = {}) {
    const loaded = await loadStyle();
    if (!container.isConnected) return null;
    const map = new MapLibre({
        container, style: loaded, center, zoom: 15, minZoom: 6, maxBounds: CAMBODIA, maxPitch: 0, dragRotate: false, pitchWithRotate: false,
        attributionControl: { compact: true }, ...options,
    });
    map.touchZoomRotate.disableRotation();
    map.keyboard.disableRotation();
    return map;
}

export function shopMarker(map, place) {
    const element = document.createElement('div');
    element.className = 'rounded-full border-2 border-white bg-ink px-2.5 text-[13px] leading-6 font-medium text-white shadow';
    element.textContent = 'ហាង';
    return new Marker({ element }).setLngLat(place).addTo(map);
}
