import { tspl, ypl, yplState, YPL_STATE } from './labelLanguages';
import { asks, printsLabels } from './phoneApp';

/** The ways to a label printer. Each is a line: send(bytes), ask(bytes) for what the printer answers, and close(). */
const PROBLEMS = {
    off: 'Bluetooth បិទ។ សូមបើក Bluetooth រួចសាកម្ដងទៀត។',
    denied: 'App មិនទាន់មានសិទ្ធិភ្ជាប់ម៉ាស៊ីនបោះពុម្ពទេ។ សូមអនុញ្ញាត រួចសាកម្ដងទៀត។',
    unreachable: 'ភ្ជាប់ម៉ាស៊ីនស្លាកមិនបាន។ សូមពិនិត្យថាវាបើក នៅជិត និងមិនកំពុងភ្ជាប់ជាមួយទូរស័ព្ទ ឬ App ផ្សេង។',
    cover: 'គម្របម៉ាស៊ីនស្លាកបើក ឬក្រដាសដាក់មិនត្រូវ។ សូមបិទវាឲ្យជិត។',
    paper: 'អស់ក្រដាសស្លាកហើយ។ សូមដាក់ក្រដាសថ្មី។',
    power: 'ថ្មម៉ាស៊ីនស្លាកខ្សោយ។ សូមសាកថ្មវាសិន។',
    hot: 'ម៉ាស៊ីនស្លាកក្ដៅពេក។ សូមទុកវាឲ្យត្រជាក់បន្តិច។',
    busy: 'ម៉ាស៊ីនស្លាកមិនទាន់រួចរាល់។ សូមបិទ បើកវាម្ដងទៀត។',
};
const problem = (why) => new Error(PROBLEMS[why] ?? 'បោះពុម្ពមិនបាន។ សូមសាកម្ដងទៀត។');
const wait = (ms) => new Promise((done) => setTimeout(done, ms));

/** By the Android app: Bluetooth or a USB cable. It keeps the line open until close(). */
function appLine(to) {
    const say = async (bytes, answer) => {
        let text = '';
        for (let i = 0; i < bytes.length; i += 8192) text += String.fromCharCode(...bytes.subarray(i, i + 8192));
        const said = await asks('line', { to, data: btoa(text), wait: answer });
        if (said?.problem) throw problem(said.problem);
        return Uint8Array.from(atob(said?.got ?? ''), (c) => c.charCodeAt(0));
    };
    return { send: (bytes) => say(bytes, 0), ask: (bytes) => say(bytes, 900), close: () => asks('hangUp', { to }) };
}

/** By the browser itself: Chrome or Edge, on a computer or Android. The Y50P and its relatives only. */
export const canBluetooth = Boolean(navigator.bluetooth) && window.isSecureContext && !window.MuoyApp;
const SERVICE = 0x18f0;
let device = null;
/** Asks for the printer in the browser's window: those with a known name, or everything that is near. Gives its name. */
export async function findDevice(all = false) {
    const which = all ? { acceptAllDevices: true } : { filters: ['DP_', 'DP-', 'Y50', 'KNAON'].map((namePrefix) => ({ namePrefix })) };
    const next = await navigator.bluetooth.requestDevice({ ...which, optionalServices: [SERVICE] });
    if (device && device !== next) device.gatt.disconnect();
    device = next;
    return device.name ?? '';
}
async function browserLine() {
    if (!device) await findDevice();
    let out, got = [], heard = null;
    const hear = (e) => { got.push(...new Uint8Array(e.target.value.buffer)); if (yplState(got) !== null) heard?.(); };
    let back;
    try {
        const service = await (await device.gatt.connect()).getPrimaryService(SERVICE);
        out = await service.getCharacteristic(0x2af1);
        back = await service.getCharacteristic(0x2af0);
        await back.startNotifications();
        back.addEventListener('characteristicvaluechanged', hear);
    } catch {
        device.gatt.disconnect();
        device = null; // the next try may choose another one
        throw problem('unreachable');
    }
    const send = async (bytes) => {
        try {
            for (let i = 0; i < bytes.length; i += 20) {
                await out.writeValueWithoutResponse(bytes.slice(i, i + 20)); // small and slow: nobody tells when it was too much
                await wait(8);
            }
        } catch {
            throw problem('unreachable');
        }
    };
    return {
        send,
        async ask(bytes) {
            got = [];
            const answer = new Promise((done) => { heard = done; setTimeout(done, 900); });
            await send(bytes);
            await answer;
            return Uint8Array.from(got);
        },
        close: async () => { back.removeEventListener('characteristicvaluechanged', hear); },
    };
}

/** Waits until the printer has done what it was sent. One that never answers is trusted. */
async function ready(line) {
    for (const end = Date.now() + 20000; !line.silent;) {
        const state = yplState(await line.ask(YPL_STATE));
        if (state === 0) { line.spoke = true; return; }
        if (state === null) {
            line.quiet = (line.quiet ?? 0) + 1;
            if (!line.spoke && line.quiet >= 3) line.silent = true;
        } else {
            line.spoke = true;
            const why = state & 2 ? 'cover' : state & 4 ? 'paper' : state & 8 ? 'power' : state & 16 ? 'hot' : '';
            if (why) throw problem(why);
        }
        if (Date.now() > end) throw problem('busy');
        if (!line.silent) await wait(250);
    }
}

export const speaks = (name) => (/Y50|^DP[_-]|KNAON|YP11|A50/i.test(name) ? 'ypl' : 'tspl');

/**
 * Prints each of labels: { picture(), count }. printed(n) hears how many came out; stopped() says whether to go on.
 * to: a printer of the app, or 'ble'; name: what it is called.
 * Gives whether the printer answered in YPL. One that did not may have fed empty paper: it does that with words it does not know.
 */
export async function printLabels(labels, { to, name = '', language, kind, printed, stopped }) {
    const line = printsLabels ? appLine(to) : await browserLine();
    let done = 0;
    try {
        if (language === 'tspl' && speaks(name) === 'ypl' && yplState(await line.ask(YPL_STATE)) !== null) language = 'ypl'; // chosen by mistake
        for (const { picture, count } of labels) {
            if (language === 'tspl') {
                if (stopped()) break;
                await line.send(tspl(picture(), kind, count));
                printed(done += count);
                continue;
            }
            const bytes = ypl(picture(), kind);
            for (let i = 0; i < count && !stopped(); i++) {
                await ready(line);
                await line.send(bytes);
                printed(done += 1);
            }
        }
        if (done && language === 'ypl') await ready(line); // the paper may have ended with the last one
        return Boolean(line.spoke);
    } finally {
        await line.close().catch(() => {});
    }
}
