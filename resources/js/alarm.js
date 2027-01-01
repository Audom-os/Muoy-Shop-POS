import { reactive, watch } from 'vue';
import api from './api';
import { ringsItself, tell } from './phoneApp';
import { toast } from './store';

/**
 * Rings for new website orders, for ten seconds or until someone has seen them on any device.
 * The Android app does it itself, also while it is closed (OrderWatch.kt there); here it only gets the window with the orders.
 * A browser rings while a page of the shop's own area is open.
 */
const KEY = 'muoy-alarm';
const HEARD = 'muoy-heard'; // orders this device knows already; several open pages share it, so only one of them rings
const read = (key) => { try { return JSON.parse(localStorage.getItem(key)); } catch { return null; } };
const write = (key, value) => { try { localStorage.setItem(key, JSON.stringify(value)); } catch { /* private window */ } };

export const alarm = reactive({ sound: read(KEY) !== false, orders: [], blocked: false, settings: false });

/** Tells the app to listen for orders. Called when a signed-in page opens. */
export const startAlarm = () => { if (ringsItself) tell('watch', { on: alarm.sound }); else probe(); };
/** After signing out nothing rings. The switch stays as it was. */
export const stopAlarm = () => { if (ringsItself) tell('watch', { on: false }); };
watch(() => alarm.sound, (on) => {
    write(KEY, on);
    if (!on) hush();
    startAlarm();
});

const RING_FOR = 10000;
let player = null;
let timer = null;
export const isRinging = () => Boolean(timer) && alarm.orders.length > 0;
function hush() {
    clearTimeout(timer);
    timer = null;
    player?.pause();
    navigator.vibrate?.(0);
}
async function play() {
    player ??= Object.assign(new Audio('/sounds/order.wav'), { loop: true });
    player.currentTime = 0;
    try {
        await player.play();
        alarm.blocked = false;
    } catch {
        alarm.blocked = true; // browsers keep a page silent until someone has touched it
    }
}
function ring() {
    hush();
    timer = setTimeout(hush, RING_FOR);
    navigator.vibrate?.([500, 200, 500, 200, 500, 1600, 500, 200, 500, 200, 500]);
    play();
}
/** For trying it. The app waits five seconds, to lock the phone meanwhile. */
export const tryAlarm = () => (ringsItself ? tell('alarmTest') : ring());

let probed = false;
function probe() {
    if (probed || !window.AudioContext) return;
    probed = true;
    const context = new AudioContext();
    alarm.blocked = context.state === 'suspended' && !navigator.userActivation?.hasBeenActive;
    context.close().catch(() => {});
    const touched = () => {
        alarm.blocked = false;
        if (timer && player?.paused) play();
    };
    for (const event of ['pointerup', 'keydown']) window.addEventListener(event, touched, { capture: true });
}

/** The latest orders, as the server tells them: { id, order_no, name, total, rings }. */
export function hear(recent) {
    const known = read(HEARD);
    const fresh = known ? recent.filter((o) => o.rings && !known.includes(o.id)) : [];
    const ids = [...new Set([...recent.map((o) => o.id), ...(known ?? [])])].slice(0, 60);
    if (ids.join() !== known?.join()) write(HEARD, ids);
    if (ringsItself) {
        if (fresh.length && alarm.sound) tell('poke'); // it looks at once, instead of at its next turn
        else if (fresh.length) toast('មានការបញ្ជាទិញថ្មីពី Website');
        return;
    }
    const over = new Set(recent.filter((o) => !o.rings).map((o) => o.id)); // seen on another device
    alarm.orders = alarm.orders.filter((o) => !over.has(o.id));
    if (!alarm.orders.length && !fresh.length && timer && player) hush();
    if (!fresh.length) return;
    if (!alarm.sound) return toast('មានការបញ្ជាទិញថ្មីពី Website');
    alarm.orders.push(...fresh);
    ring();
}

/** Someone has seen them here, so no other device rings for them. */
export function answerAlarm() {
    const ids = alarm.orders.map((o) => o.id).filter((id) => id !== 'test');
    alarm.orders = [];
    hush();
    if (ringsItself) tell('answer');
    else if (ids.length) api.post('admin/orders/seen', { ids }).catch(() => {}); // the others stop by themselves
}

if (ringsItself) window.muoyRinging = (orders) => { alarm.orders = orders ?? []; };
