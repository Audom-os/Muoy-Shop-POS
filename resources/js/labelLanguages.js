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

const PAPER = { gap: 0, mark: 1, long: 2 };
/** One label, as the maker's own app sends it. squeeze is only said, the printer does nothing with it. */
export function ypl(label, kind = 'gap', squeeze = 8) {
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
export function tspl({ width, height, rows }, kind, copies) {
    const wide = width / 8;
    const picture = new Uint8Array(wide * height).fill(0xff);
    rows.forEach((row, y) => row.forEach((black, x) => { if (black) picture[y * wide + (x >> 3)] &= ~(0x80 >> (x & 7)); }));
    const paper = { gap: 'GAP 2 mm,0 mm', mark: 'BLINE 2 mm,0 mm', long: 'GAP 0 mm,0 mm' }[kind];
    const text = (t) => new TextEncoder().encode(t);
    const parts = [text(`SIZE ${wide} mm,${height / 8} mm\r\n${paper}\r\nDIRECTION 0\r\nREFERENCE 0,0\r\nCLS\r\nBITMAP 0,0,${wide},${height},0,`), picture, text(`\r\nPRINT 1,${copies}\r\n`)];
    const all = new Uint8Array(parts.reduce((n, p) => n + p.length, 0));
    parts.reduce((at, p) => (all.set(p, at), at + p.length), 0);
    return all;
}
