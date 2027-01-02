import { computed, ref, shallowRef, watch } from 'vue';
import api, { net } from './api';
import { dropSale, keepSale, keptSales } from './kept';
import { nothingToLose } from './live';
import { auth } from './store';

/**
 * Sales are finished on this device and sent right after, so nobody waits for a slow connection. Without Internet they
 * stay here until it is back. Each carries its own key: sent twice, it is still written once.
 */
export const unsent = ref([]); // { key, no, at, payload, sale, error }
/** The app asks this after a long while in the background, before it closes the page to give its memory back (lib/shop_page.dart there). */
window.muoyMayRest = () => !unsent.value.length && nothingToLose();
/** The newest sale that reached the server: { key, sale }. */
export const lastSent = shallowRef(null);
const SLOW = 8000; // until then a sale is simply on its way
const clock = ref(Date.now());
export const late = computed(() => unsent.value.filter((row) => row.error || !net.online || clock.value - row.at > SLOW));

const arrived = new Set(); // called with each sale the server wrote
export const onSent = (fn) => { arrived.add(fn); };

const two = (n) => String(n).padStart(2, '0');
/** The number on a receipt until the invoice has one: T0102-153045 for 2 January, 15:30:45. */
function shortName(at) {
    const d = new Date(at);
    return `T${two(d.getMonth() + 1)}${two(d.getDate())}-${two(d.getHours())}${two(d.getMinutes())}${two(d.getSeconds())}`;
}
// crypto.randomUUID() only exists on https pages.
const newKey = () => '10000000-1000-4000-8000-100000000000'.replace(/[018]/g, (c) => (c ^ (crypto.getRandomValues(new Uint8Array(1))[0] & (15 >> (c / 4)))).toString(16));

const send = (row) => api.post('admin/sales', { ...row.payload, client_key: row.key, offline_no: row.no, ago: Math.max(0, Math.round((Date.now() - row.at) / 1000)) }, { timeout: 30000 });

/** Looks in the store too: another tab, or the last visit, may have left something there. */
async function gather() {
    const kept = await keptSales().catch(() => []);
    const here = new Set(unsent.value.map((row) => row.key));
    const more = kept.filter((row) => !here.has(row.key));
    if (more.length) unsent.value = [...unsent.value, ...more].sort((a, b) => a.at - b.at);
}

/** all: also those the server refused a moment ago. */
async function sendEach(all) {
    await gather();
    for (const { key } of [...unsent.value]) {
        const row = unsent.value.find((r) => r.key === key);
        if (!row || !auth.user) continue;
        if (row.error && !all && Date.now() - row.tried < 60000) continue;
        row.tried = Date.now();
        try {
            const sale = await send(row);
            await dropSale(key).catch(() => {});
            for (const fn of arrived) fn(sale);
            unsent.value = unsent.value.filter((r) => r.key !== key);
            lastSent.value = { key, sale };
        } catch (e) {
            if (!e.status || e.status === 401 || e.status === 419) return; // no connection, or signed out: later
            row.error = e.message;
        }
    }
}

let sending = null;
let again = false;
export function sendSales(all = false) {
    if (sending) again = true;
    // One tab at a time.
    sending ??= (navigator.locks ? navigator.locks.request('muoy-send', () => sendEach(all)) : sendEach(all)).catch(() => {}).finally(() => {
        sending = null;
        if (again) {
            again = false;
            sendSales();
        }
    });
    return sending;
}

/** Finishes a sale. Returns what the till shows, before the server has answered. */
export async function sell(payload, sale) {
    const at = Date.now();
    const row = { key: newKey(), no: shortName(at), at, payload, error: '' };
    row.sale = { ...sale, client_key: row.key, invoice_no: row.no, sold_at: new Date(at).toISOString(), unsent: true };
    try {
        await keepSale(row);
    } catch {
        // This browser keeps nothing, so the sale is only done when the server has it.
        return send(row);
    }
    unsent.value = [...unsent.value, row];
    sendSales();
    return row.sale;
}

/** A sale whose money the bank has already reported: only the server can tie the two together. */
export const sellNow = (payload) => {
    const at = Date.now();
    return send({ key: newKey(), no: shortName(at), at, payload });
};

/** For a sale that the server refuses for good. */
export async function giveUp(row) {
    await dropSale(row.key).catch(() => {});
    unsent.value = unsent.value.filter((r) => r.key !== row.key);
}

/** From the first page of the shop's own area on, for as long as it is open. */
let started = false;
export function startSending() {
    sendSales();
    if (started) return;
    started = true;
    watch(() => net.online, (on) => { if (on) sendSales(); });
    setInterval(() => {
        if (!unsent.value.length) return;
        clock.value = Date.now();
        if (net.online && !sending) sendSales();
    }, 5000);
}
