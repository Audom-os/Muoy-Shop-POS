import { shop } from './store';

export const MAX_KM = 25;
const ROAD = 1.3; // roads are longer than the straight line

/** The shop's own place on the map, or null until it is marked in the settings. */
export function shopPlace() {
    const { shop_lat: lat, shop_lng: lng } = shop.settings;
    return lat && lng ? { lat: Number(lat), lng: Number(lng) } : null;
}

/** The Grab fee to a place, the same sum as App\Support\GrabFee, which decides. */
export function grabQuote(place) {
    const from = shopPlace();
    if (!from || !place) return null;
    const rad = (degrees) => (degrees * Math.PI) / 180;
    const a = Math.sin(rad(place.lat - from.lat) / 2) ** 2
        + Math.cos(rad(from.lat)) * Math.cos(rad(place.lat)) * Math.sin(rad(place.lng - from.lng) / 2) ** 2;
    const km = Math.round(2 * 6371 * Math.asin(Math.min(1, Math.sqrt(a))) * ROAD * 10) / 10;
    const s = shop.settings;
    const riel = Math.ceil(Math.max(Number(s.grab_min), Math.round(Number(s.grab_base) + Number(s.grab_per_km) * km)) / 100) * 100;
    return { km, riel, usd: Math.round((riel / Math.max(1, Number(s.exchange_rate))) * 100) / 100, tooFar: km > MAX_KM };
}
