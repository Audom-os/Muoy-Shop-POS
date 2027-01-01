import { FAMILY, isLuck, LUCK_ASKS, LUCK_MODEL, LUCK_SPEED, luckHeat, luckOut, luckSpeed, one, tspl, usual, yplState, YPL_MODEL, YPL_STATE } from './labelLanguages';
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

const letters = (bytes) => String.fromCharCode(...bytes).replace(/[^\x20-\x7e]+/g, ' ').trim().slice(0, 40);
const numbers = (bytes) => [...bytes].slice(0, 24).map((b) => b.toString(16).padStart(2, '0')).join(' ');
/** Asks the printer who it is, in both ways it may understand. Prints nothing. language: what it answered in, or empty. */
async function meet(line) {
    let said = await line.ask(YPL_STATE);
    if (yplState(said) === null) said = await line.ask(YPL_STATE); // the first words after connecting may get lost
    if (yplState(said) !== null) return { language: 'ypl', said: `Y ${letters(await line.ask(YPL_MODEL))}` };
    const name = await line.ask(LUCK_MODEL);
    return { language: letters(name).length > 1 ? 'luck' : '', said: `${numbers(said) || '-'} / ${numbers(name) || '-'} ${letters(name)}`.trim() };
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

/** One label, and the time it takes to come out. */
async function put(line, language, label, kind, how) {
    if (language === 'ypl') await ready(line);
    await line.send(one(language, label, kind, how));
    if (language !== 'ypl') await wait(700 + label.height * 4);
}

/** Prints a label with a number on it in every language a Y50P may speak. Gives what the printer said about itself. */
export async function tryLanguages(pictureOf, { to, tried }) {
    const line = printsLabels ? appLine(to) : await browserLine();
    try {
        const { said } = await meet(line);
        for (const [i, language] of FAMILY.entries()) {
            tried(i + 1);
            await put(line, language, pictureOf(i + 1), 'gap').catch((e) => { if (e.message === PROBLEMS.unreachable) throw e; });
            await wait(1200); // what was not understood must not run into the next
        }
        return said;
    } finally {
        await line.close().catch(() => {});
    }
}

/**
 * Prints the same label with a number on it, each one darker, and then at other speeds when the printer says how fast it goes now.
 * Gives { levels: [{ burn, speed }], said }: what number 1, 2, … was, and the printer's own words.
 */
export async function tryDark(pictureOf, { to, language, tried }) {
    const line = printsLabels ? appLine(to) : await browserLine();
    try {
        const said = [letters(await line.ask(LUCK_MODEL))];
        for (const bytes of LUCK_ASKS) said.push(numbers(await line.ask(bytes)) || '-');
        const answer = await line.ask(LUCK_SPEED), speed = answer.at(-1);
        said.push(numbers(answer) || '-');
        const levels = [6, 9, 12, 15].map((burn) => ({ burn, speed: -1 }));
        if (answer.length && speed <= 2) for (const other of [0, 1, 2]) if (other !== speed) levels.push({ burn: 12, speed: other });
        for (const [i, level] of levels.entries()) {
            tried(i + 1, levels.length);
            const how = { dark: 3, ...level };
            await setHeat(line, how);
            await put(line, language, pictureOf(i + 1), 'gap', { ...how, first: !i, last: i + 1 === levels.length });
        }
        if (levels.at(-1).speed >= 0) await line.send(luckSpeed(speed)); // as it was
        return { levels, said: said.join(' / ') };
    } finally {
        await line.close().catch(() => {});
    }
}
async function setHeat(line, how) {
    for (const bytes of luckHeat(how)) {
        await line.send(bytes);
        await wait(80);
    }
}

/** After new paper, or when it was pulled: the next label lies right again. */
export async function straighten({ to, language }) {
    const line = printsLabels ? appLine(to) : await browserLine();
    try {
        await line.send(luckOut(language, true));
        await wait(1500);
    } finally {
        await line.close().catch(() => {});
    }
}

/**
 * Prints each of labels: { picture(), count }. printed(n) hears how many came out; stopped() says whether to go on.
 * to: a printer of the app, or 'ble'; name: what it is called; dark: 1 to 3; burn, speed: for 3, the clearest of tryDark; family: it is a Y50P or alike; sure: its language was seen on paper.
 * Gives the language, or an empty text when nothing was printed because the printer does not say which one it speaks.
 */
export async function printLabels(labels, { to, name, family, sure, language, kind, dark, burn, speed, printed, stopped }) {
    const line = printsLabels ? appLine(to) : await browserLine();
    const all = labels.reduce((n, l) => n + l.count, 0);
    let done = 0;
    try {
        if (family && !sure) {
            language = usual(name) || (await meet(line)).language;
            if (!language) return '';
        }
        if (isLuck(language)) await setHeat(line, { dark, burn, speed: dark === 3 ? speed : -1 });
        for (const { picture, count } of labels) {
            if (language === 'tspl') {
                if (stopped()) break;
                await line.send(tspl(picture(), kind, count, dark));
                printed(done += count);
                continue;
            }
            const label = picture();
            for (let i = 0; i < count && !stopped(); i++) {
                await put(line, language, label, kind, { dark, burn, first: !done, last: done + 1 === all });
                printed(done += 1);
            }
        }
        if (done && done < all && isLuck(language) && language !== 'aiyin' && kind !== 'long') await line.send(luckOut(language)); // stopped halfway
        if (done && language === 'ypl') await ready(line); // the paper may have ended with the last one
        return language;
    } finally {
        await line.close().catch(() => {});
    }
}
