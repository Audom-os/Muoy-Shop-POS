/**
 * What label printers understand. A label is { width, height, rows }: dots, 8 in a millimetre, each row one byte per dot, 1 = black.
 *
 * YPL, for the Y50P and its relatives (DP_Y50P_…, KNAON, FlashLabel): frames with a checksum, and the picture in runs of one colour.
 * Worked out by Shaun Lastra, https://github.com/slastra/yplib (MIT, © 2026 Shaun Lastra); this is a port of it.
 */
const TABLE = Array.from({ length: 256 }, (_, n) => {
    for (let k = 0; k < 8; k++) n = n & 1 ? 0xedb88320 ^ (n >>> 1) : n >>> 1;
    return n >>> 0;
});
function checksum(bytes) {
    let sum = 0xca896ade;
    for (const b of bytes) sum = (sum >>> 8) ^ TABLE[(sum ^ b) & 0xff];
    return ~sum >>> 0;
}
const two = (n) => [n & 0xff, (n >> 8) & 0xff];

/** how: 1 asks or does something, 4 sets a value. */
function frame(group, what, how = 1, data = []) {
    const inside = [group, what, how, ...two(data.length), ...data];
    const sum = checksum(inside);
    return [0x1a, 1, ...two(inside.length), ...inside, ...two(sum), ...two(sum >>> 16), 0xa1];
}
const STATE = frame(5, 0x0b);
const times = (n, bytes) => Array(n).fill(bytes).flat();

/** Each row says how many dots are white, how many are black, and so on. A row of another width would hang the printer. */
function runs({ width, rows }) {
    const out = [];
    for (const row of rows) {
        if (row.length !== width) throw new Error('row');
        out.push(0x18);
        for (let x = 0; x < width;) {
            let n = 1;
            while (n < 128 && x + n < width && row[x + n] === row[x]) n++;
            out.push((row[x] << 7) | (n - 1));
            x += n;
        }
    }
    return out;
}

/** The paper lies in the middle of these small printers: a narrow label gets white on both sides, a wide one loses its edges. */
function middle({ width, height, rows }, wide) {
    const from = Math.round((wide - width) / 2);
    return { width: wide, height, rows: rows.map((row) => Uint8Array.from({ length: wide }, (_, x) => row[x - from] ?? 0)) };
}

const PAPER = { gap: 0, mark: 1, long: 2 };
/** One label, as the maker's own app sends it. squeeze is only said, the printer does nothing with it. */
export function ypl(small, kind = 'gap', squeeze = 8) {
    const label = middle(small, 400); // other widths were never seen on the real one
    const mm = two(label.width / 8);
    const cut = kind !== 'long'; // paper without ends has no next label to look for
    return Uint8Array.from([
        ...times(2, frame(1, 4)), ...frame(1, 0xb7), ...frame(1, 7), ...frame(1, 2), ...times(6, STATE),
        ...frame(5, 0x20, 1, [PAPER[kind]]), ...frame(5, 0x11, 1, [8]), // the paper, and how dark
        ...frame(5, 0x19), ...(cut ? frame(5, 0x36) : []), ...STATE, // begin, and take the paper back to the edge of the label
        ...frame(5, 0x41, 4, mm), ...frame(5, 0x38, 4, mm), ...frame(5, 0x40, 4, [0, 0]), ...frame(5, 0x39, 4, [squeeze]),
        ...runs(cut ? label : { ...label, rows: [...label.rows, ...Array(120).fill(new Uint8Array(label.width))] }),
        ...(cut ? [...frame(5, 0x21), ...frame(5, 0x37)] : []), ...frame(5, 0x1a), ...times(10, STATE), // up to where it is torn off
    ]);
}
export const YPL_STATE = Uint8Array.from(STATE);

export const YPL_MODEL = Uint8Array.from(frame(1, 4));

/**
 * The same maker's other printers, often called DP_…: short commands that begin with 10 FF, and the picture as on a receipt.
 * With the wrong word to begin with they feed the paper and print nothing, so there are three of them.
 * From https://github.com/ChiaraCannolee/thermal-pocket-printer-basic, https://github.com/0xMH/fichero-printer and https://github.com/tomLadder/thermoprint.
 */
const BEGIN = { luck: [0x10, 0xff, 0xf1, 3], luck2: [0x10, 0xff, 0xf1, 2], aiyin: [0x10, 0xff, 0xfe, 1] };
const WAKE = Array(12).fill(0);
const HEAT = { 1: [1], 2: [2, 3], 3: [2, 3, 4, 5] }; // some know 0 to 2, others 0 to 5 or 15; what is too much they refuse
const heats = (dark, heat) => (dark === 3 && heat ? [heat] : HEAT[dark]);
const density = (n) => [0x10, 0xff, 0x10, 0, n];
/** How dark, said before a label as the maker's app does; some do not listen to it in between. heat: what was seen on paper to be the clearest. */
export const luckHeat = (dark, heat) => heats(dark, heat).map((n) => Uint8Array.from([...WAKE, ...density(n)]));
/** Answered with OK, or ER for more than the printer can. */
export const luckDensity = (n) => Uint8Array.from(density(n));
/** What it says of its battery, how dark it is set and how fast. Nothing is changed. */
export const LUCK_ASKS = [[0x10, 0xff, 0x50, 0xf1], [0x10, 0xff, 0x11], [0x10, 0xff, 0x20, 0xa0]].map((b) => Uint8Array.from(b));
/**
 * first, last: of those printed in one go. In between, the paper does not go to where it is torn off and back.
 * The white below the picture is not sent: one that ends in the gap makes the printer look for the next gap, and an empty label comes out.
 */
function luck(language, small, kind, { dark = 2, heat = 0, first = true, last = true } = {}) {
    const all = middle(small, 384).rows;
    const cut = kind !== 'long', own = language === 'aiyin';
    const rows = cut ? all.slice(0, Math.max(1, all.findLastIndex((row) => row.includes(1)) + 1)) : all, height = rows.length;
    const picture = rows.flatMap((row) => Array.from({ length: 48 }, (_, i) => { let b = 0; for (let k = 0; k < 8; k++) b = (b << 1) | row[i * 8 + k]; return b; }));
    return Uint8Array.from([
        ...(own ? [0x10, 0xff, 0x84, PAPER[kind]] : []), ...WAKE, ...BEGIN[language], ...WAKE,
        ...heats(dark, heat).flatMap(density),
        ...(cut && !own && first ? [0x1f, 0x11, 0x51] : []), // take the paper back to the edge of the label
        0x1d, 0x76, 0x30, 0, 48, 0, ...two(height), ...picture,
        ...(cut ? [0x1d, 0x0c] : [0x1b, 0x4a, 120]), ...(cut && !own && last ? [0x1f, 0x11, 0x50] : []), // the next label, up to where it is torn off
        ...BEGIN[language].slice(0, 3), 0x45,
    ]);
}
export const isLuck = (language) => language in BEGIN;
/** Takes the paper out to where it is torn off; next: of the label after this one, when it lies askew. */
export const luckOut = (language, next = false) => Uint8Array.from([...WAKE, ...BEGIN[language], ...WAKE, ...(next ? [0x1d, 0x0c] : []), 0x1f, 0x11, 0x50, ...BEGIN[language].slice(0, 3), 0x45]);
export const LUCK_MODEL = Uint8Array.from([...WAKE, 0x10, 0xff, 0x20, 0xf0]);

/** Seen on paper: the shop's own DP_Y50P_1282 speaks this one. Empty for a name that tells nothing. */
export const usual = (name) => (/^DP[_-]/i.test(name) ? 'luck' : '');

/** What a Y50P may speak, the likely ones first. Its label with number 1, 2, … shows which (Labels.vue). */
export const FAMILY = ['luck', 'ypl', 'aiyin', 'luck2', 'tsplmid'];
/** One label in one of these languages. */
export function one(language, label, kind, how) {
    if (language === 'ypl') return ypl(label, kind);
    return language === 'tsplmid' ? tspl(middle(label, 384), kind, 1, how?.dark) : luck(language, label, kind, how);
}

/** What the printer said about itself last: 0 when it is ready, null when it said nothing. */
export function yplState(bytes) {
    for (let i = bytes.length - 9; i >= 0; i--) {
        if (bytes[i] !== 0x1a || bytes[i + 1] !== 1) continue;
        const inside = bytes.slice(i + 4, i + 4 + (bytes[i + 2] | (bytes[i + 3] << 8)));
        if (inside[0] === 5 && inside[1] === 0x0b && inside[2] === 2 && inside.length > 8) return inside[8];
    }
    return null;
}

/** TSPL, for most other label printers, such as Xprinter. Here a 0 is black. */
export function tspl({ width, height, rows }, kind, copies, dark = 2) {
    const wide = width / 8;
    const picture = new Uint8Array(wide * height).fill(0xff);
    rows.forEach((row, y) => row.forEach((black, x) => { if (black) picture[y * wide + (x >> 3)] &= ~(0x80 >> (x & 7)); }));
    const paper = { gap: 'GAP 2 mm,0 mm', mark: 'BLINE 2 mm,0 mm', long: 'GAP 0 mm,0 mm' }[kind];
    const text = (t) => new TextEncoder().encode(t);
    const parts = [text(`SIZE ${wide} mm,${height / 8} mm\r\n${paper}\r\nDENSITY ${{ 1: 8, 2: 11, 3: 14 }[dark]}\r\nDIRECTION 0\r\nREFERENCE 0,0\r\nCLS\r\nBITMAP 0,0,${wide},${height},0,`), picture, text(`\r\nPRINT 1,${copies}\r\n`)];
    const all = new Uint8Array(parts.reduce((n, p) => n + p.length, 0));
    parts.reduce((at, p) => (all.set(p, at), at + p.length), 0);
    return all;
}
