import makeQr from 'qrcode-generator';
import { reactive, watch } from 'vue';
import { code128 } from './code128';
import { usd } from './format';
import { FAMILY, usual } from './labelLanguages';
import { shop } from './store';

/**
 * Labels with a barcode to stick on the goods: what is on them, and how big they are. Each device keeps its own.
 * to: a printer of the Android app, 'ble' for a Y50P from the browser, 'system' for the browser's print window.
 */
const KEY = 'muoy-labels';
export const DARK = { 1: 'ធម្មតា', 2: 'ដិត', 3: 'ដិតបំផុត' };
/** A printer whose language is known by its name needs no test. */
const own = (l) => (usual(l.toName) ? Object.assign(l, { language: usual(l.toName), sure: true }) : l);
export const SIZES = [[50, 30], [50, 40], [50, 25], [50, 20], [40, 30], [40, 20], [30, 20], [30, 15]];
export const KINDS = { gap: 'ស្លាកដាច់ៗ', mark: 'មានសញ្ញាខ្មៅ', long: 'ក្រដាសវែង' };
const whole = (v, least, most, usual) => (Number.isFinite(Number(v)) && v !== null && v !== '' ? Math.min(most, Math.max(least, Math.round(Number(v)))) : usual);
const clean = (l) => own({
    width: whole(l?.width, 15, 80, 50),
    height: whole(l?.height, 10, 100, 30),
    kind: l?.kind in KINDS ? l.kind : 'gap',
    code: l?.code === 'qr' ? 'qr' : 'bars',
    name: l?.name !== false,
    price: l?.price !== false,
    shop: l?.shop === true,
    dark: whole(l?.dark, 1, 3, 2),
    burn: whole(l?.burn, 0, 15, 0), // for the darkest: what was seen on paper to be the clearest
    speed: whole(l?.speed, -1, 2, -1),
    right: whole(l?.right, -10, 10, 0),
    down: whole(l?.down, -10, 10, 0),
    to: typeof l?.to === 'string' ? l.to : '',
    toName: typeof l?.toName === 'string' ? l.toName : '',
    language: l?.language === 'tspl' || FAMILY.includes(l?.language) ? l.language : 'ypl', // tspl: any other printer, not a Y50P
    sure: l?.sure === true, // the language was seen on paper
});
function kept() {
    try { return clean(JSON.parse(localStorage.getItem(KEY))); } catch { return clean(); }
}
export const label = reactive(kept());
watch(label, () => {
    try { localStorage.setItem(KEY, JSON.stringify(label)); } catch { /* private window: kept until the page closes */ }
});
export const setSize = (width, height) => Object.assign(label, { width: whole(width, 15, 80, label.width), height: whole(height, 10, 100, label.height) });

/** What is going to be printed: { product, count }. It stays while one looks at other pages. */
export const chosen = reactive([]);
export function choose(product, count = 1) {
    const there = chosen.find((c) => c.product.id === product.id);
    if (there) there.count = Math.min(999, Number(there.count || 0) + count);
    else chosen.push({ product, count });
}

const FONT = '"Kantumruy Pro", "Khmer OS Battambang", "Leelawadee UI", sans-serif';
export const fontsReady = () => Promise.all([500, 700].map((w) => document.fonts.load(`${w} 24px "Kantumruy Pro"`, 'កក្កា Aa1$'))).catch(() => {});

/** Khmer has no spaces between words; the browser knows where one ends. What does not fit ends in … */
const words = (text) => (window.Intl?.Segmenter ? [...new Intl.Segmenter('km', { granularity: 'word' }).segment(text)].map((s) => s.segment) : text.split(/(?<=\s)/));
function lines(pen, text, width, most) {
    const out = [''];
    for (const word of words(text)) {
        if (!out.at(-1) || pen.measureText((out.at(-1) + word).trimEnd()).width <= width) out[out.length - 1] += word;
        else out.push(word.trimStart());
    }
    const shown = out.map((l) => l.trim()).filter(Boolean);
    if (shown.length > most) shown.splice(most, Infinity, '…');
    if (shown.length > most) shown.splice(most - 1, 2, `${shown[most - 1]}…`);
    return shown.map((line) => {
        while (line.length > 1 && pen.measureText(line).width > width) line = `${line.replace(/…$/, '').slice(0, -1)}…`;
        return line;
    });
}

/** The code stands on the label by itself: not in the name too, so that the letters can be bigger. */
const nameOn = (product, sku) => {
    const name = String(product.name).split(/\s+/).filter((w) => !(w.length > 3 && /\d/.test(w) && sku.startsWith(w))).join(' ');
    return name.replace(/^[\s–-]+|[\s–-]+$/g, '') || String(product.name);
};

const DOTS = 8; // in a millimetre
export const priceOn = (p) => usd(p.sale_price ?? p.price); // not a promotion: that ends, and the label stays

/** The widest bars that fit, or 0 when a scanner could not read them any more. */
function barsFit(text, width) {
    const bars = code128(text);
    const all = bars?.reduce((a, b) => a + b, 0) ?? Infinity;
    return [3, 2].find((dot) => (all + 12) * dot <= width) ?? 0;
}
/** A long code on a small label: bars would be too thin. */
export const needsQr = (sku) => label.code === 'bars' && !barsFit(String(sku), label.width * DOTS);

/** Draws one label, in black and white only, exactly as the printer puts it on the paper. */
export function draw(product) {
    const width = label.width * DOTS, height = label.height * DOTS, sku = String(product.sku ?? ''), name = nameOn(product, sku);
    const canvas = Object.assign(document.createElement('canvas'), { width, height });
    const pen = canvas.getContext('2d', { willReadFrequently: true });
    pen.fillStyle = '#fff';
    pen.fillRect(0, 0, width, height);
    pen.fillStyle = '#000';
    pen.textBaseline = 'alphabetic';
    pen.translate(label.right * DOTS / 2, label.down * DOTS / 2); // steps of half a millimetre

    const size = Math.min(1.7, Math.max(0.6, Math.min(width / 400, height / 240)));
    const style = (weight, dots, least, tall) => { const px = Math.round(Math.max(least, dots * size)); return { font: `${weight} ${px}px ${FONT}`, px, tall: Math.round(px * tall) }; };
    const bold = label.dark > 1 ? 700 : 500; // thin lines come out pale
    let SHOP, NAME, CODE, PRICE;
    const grow = (by) => { [SHOP, NAME, CODE, PRICE] = [style(700, 20 * by, 15 * by, 1.25), style(bold, 26 * by, 17 * by, 1.45), style(bold, 30 * by, 21 * by, 1.15), style(700, 46 * by, 30 * by, 1.05)]; };
    grow(1);
    const end = label.language === 'tspl' ? 0 : 14; // more white at the end: a Y50P must find the gap after the picture
    const side = width >= 400 ? 16 : 12, edge = 10; // the head of a 50 mm printer is 48 mm wide
    const write = (style, text, x, top, align) => {
        pen.font = style.font;
        pen.textAlign = align;
        pen.fillText(text, x, top + Math.round(style.tall / 2 + style.px * 0.36));
    };
    const inLines = (style, text, room, most) => { pen.font = style.font; return lines(pen, text, room, most).map((line) => [style, line]); };
    const tall = (rows) => rows.reduce((sum, [style]) => sum + style.tall, 0);
    const shopName = label.shop ? shop.settings.shop_name || 'Muoy Shop' : '';
    const price = label.price ? priceOn(product) : '';
    /** On one line whatever its length: a long one gets smaller letters, it is never cut nor broken. */
    const fit = (style, text, room, px = style.px) => {
        const weight = style.font.split(' ')[0];
        pen.font = `${weight} 100px ${FONT}`;
        px = Math.floor(Math.min(px, (room / pen.measureText(text).width) * 100));
        return { font: `${weight} ${px}px ${FONT}`, px, tall: Math.round((px * style.tall) / style.px) };
    };
    /** What room is left goes to the price, which customers look for, and then to the code. */
    const filled = (rows, room, most) => {
        for (const [wanted, share] of [[price, Infinity], [sku, 1.3]]) {
            rows = rows.map(([style, line]) => (wanted && line === wanted ? [fit(style, line, room, Math.min(style.px * share, style.px + Math.max(0, most - tall(rows)) * 0.85)), line] : [style, line]));
        }
        return rows;
    };

    const dot = label.code === 'bars' ? barsFit(sku, width) : 0;
    if (dot) {
        const middle = width / 2, room = width - 2 * side;
        const foot = price ? PRICE.tall : CODE.tall;
        const space = height - 2 * edge - end - foot - 4 - Math.round(8 * size) - 40; // the bars are at least 5 mm high
        let top = [];
        for (const [withShop, most] of [[true, 2], [true, 1], [false, 2], [false, 1]]) {
            top = [...(withShop && shopName ? inLines(SHOP, shopName, room, 1) : []), ...(label.name ? inLines(NAME, name, room, most) : [])];
            if (tall(top) <= space) break;
            top = [];
        }
        let y = edge;
        for (const [style, text] of top) { write(style, text, middle, y, 'center'); y += style.tall; }
        const bottom = height - edge - end - foot;
        const gap = Math.round(8 * size); // the feet of Khmer letters reach far down
        const bars = code128(sku), all = bars.reduce((a, b) => a + b, 0) * dot;
        let x = Math.round((width - all) / 2);
        bars.forEach((n, i) => { if (i % 2 === 0) pen.fillRect(x, y + gap, n * dot, Math.min(bottom - y - gap - 4, 20 * DOTS)); x += n * dot; });
        if (!price) write(fit(CODE, sku, room), sku, middle, bottom, 'center');
        else {
            // Both on one line; when they do not fit, both get smaller.
            const wide = (style, text) => { pen.font = style.font; return pen.measureText(text).width; };
            const less = Math.min(1, (room - 10) / (wide(CODE, sku) + wide(PRICE, price)));
            const put = (style, text, x, align) => { const own = fit(style, text, room, style.px * less); write(own, text, x, bottom + Math.round((foot - own.tall) / 2), align); };
            put(CODE, sku, side, 'left');
            put(PRICE, price, width - side, 'right');
        }
    } else {
        const qr = makeQr(0, 'M');
        qr.addData(sku || ' ');
        qr.make();
        const n = qr.getModuleCount();
        const beside = width >= height * 1.25;
        const textOf = (room, most) => [...(shopName ? inLines(SHOP, shopName, room, 1) : []), ...(label.name ? inLines(NAME, name, room, most) : []), ...(sku ? [[fit(CODE, sku, room), sku]] : []), ...(price ? [[fit(PRICE, price, room), price]] : [])];
        const space = beside ? Math.min(height - 2 * edge - end, width * 0.48 - side) : Math.min(width - 2 * side, height - 2 * edge - end - tall(textOf(width - 2 * side, 1)) - 6);
        const big = Math.max(2, Math.min(10, Math.floor(space / (n + 1))));
        const wide = big * n;
        const left = beside ? side + big : Math.round((width - wide) / 2);
        const at = beside ? Math.round((height - end - wide) / 2) : edge;
        const code = (x, y, dot) => { for (let r = 0; r < n; r++) for (let c = 0; c < n; c++) if (qr.isDark(r, c)) pen.fillRect(x + c * dot, y + r * dot, dot, dot); };
        const from = beside ? left + wide + 2 * big + 2 : side, room = width - side - from;
        const most = beside ? height - 2 * edge - end : height - edge - end - (at + wide + 6);
        // As big as it can be read best, without cutting anything off.
        const BY = [2, 1.8, 1.65, 1.5, 1.35, 1.2, 1.1];
        const cut = (t) => t.some(([, line]) => line.endsWith('…'));
        // The name over the whole width and the rest beside the code: on a small label that makes the letters bigger.
        const over = beside && label.name && BY.map((by) => {
            grow(by);
            const head = inLines(NAME, name, width - 2 * side, 1), low = height - 2 * edge - end - tall(head);
            const q = Math.min(big, Math.floor(low / n)), x = side + q * n + 2 * q + 2, rest = textOf(width - side - x, 1).filter(([style]) => style !== NAME);
            return q * 8 * n >= 7 * big * n && tall(rest) <= low && !cut(head) && !cut(rest) && { by, head, low, q, x, rest };
        }).find(Boolean);
        const big1 = beside && BY.find((by) => { grow(by); const t = textOf(room, 4); return tall(t) <= most && !cut(t); });
        if (over && over.by > (big1 || 1)) {
            const { head, low, q, x } = over, rest = filled(over.rest, width - side - x, low), start = edge + tall(head);
            write(head[0][0], head[0][1], width / 2, edge, 'center');
            code(side, start + Math.round((low - q * n) / 2), q);
            let y = start + Math.round((low - tall(rest)) / 2);
            for (const [style, line] of rest) { write(style, line, x, y, 'left'); y += style.tall; }
            return blackWhite(canvas, pen);
        }
        code(left, at, big);
        if (!big1) grow(1);
        const text = filled([4, 3, 2, 1].map((k) => textOf(room, k)).find((t) => tall(t) <= most) ?? textOf(room, 1).slice(-2), room, most);
        let y = beside ? Math.round((height - end - tall(text)) / 2) : at + wide + 6;
        for (const [style, line] of text) { write(style, line, beside ? from : width / 2, y, beside ? 'left' : 'center'); y += style.tall; }
    }

    return blackWhite(canvas, pen);
}

/** A big number on a small label, to see which language a printer understands. It also fits on bigger paper. */
export function drawNumber(n) {
    const width = Math.min(240, label.width * DOTS), height = Math.min(160, label.height * DOTS);
    const canvas = Object.assign(document.createElement('canvas'), { width, height });
    const pen = canvas.getContext('2d', { willReadFrequently: true });
    pen.fillStyle = '#fff';
    pen.fillRect(0, 0, width, height);
    pen.fillStyle = '#000';
    pen.fillRect(8, 8, width - 16, 6);
    pen.fillRect(8, height - 14, width - 16, 6);
    pen.textAlign = 'center';
    pen.font = `700 ${Math.round(height * 0.75)}px ${FONT}`;
    pen.fillText(String(n), width / 2, height * 0.77);
    return blackWhite(canvas, pen);
}

/** To see how dark is best: a number, a code, letters, and a black band. White lines in the band, always at the same place, are dirt on the head. */
export function drawDark(n) {
    const width = label.width * DOTS, height = label.height * DOTS, tall = Math.min(height - 14, 160);
    const canvas = Object.assign(document.createElement('canvas'), { width, height });
    const pen = canvas.getContext('2d', { willReadFrequently: true });
    pen.fillStyle = '#fff';
    pen.fillRect(0, 0, width, height);
    pen.fillStyle = '#000';
    const band = Math.round(tall * 0.25), from = band + 16, room = tall - from - 4, half = Math.round(width * 0.42);
    pen.fillRect(0, 8, width, band);
    pen.textAlign = 'center';
    pen.font = `700 ${Math.round(room * 1.1)}px ${FONT}`;
    pen.fillText(String(n), half / 2, from + room * 0.9);
    const bars = code128('12');
    let x = half;
    bars.forEach((w, i) => { if (i % 2 === 0) pen.fillRect(x, from, w * 2, Math.round(room * 0.5)); x += w * 2; });
    pen.textAlign = 'left';
    pen.font = `700 ${Math.round(room * 0.32)}px ${FONT}`;
    pen.fillText('មួយ $1.25', half, from + room * 0.82, width - half - 8);
    return blackWhite(canvas, pen);
}

function blackWhite(canvas, pen) {
    const { width, height } = canvas;
    // The printer knows no grey.
    const picture = pen.getImageData(0, 0, width, height);
    const rows = Array.from({ length: height }, () => new Uint8Array(width));
    for (let i = 0; i < width * height; i++) {
        const black = picture.data[i * 4] < [0, 140, 165, 200][label.dark];
        picture.data.fill(black ? 0 : 255, i * 4, i * 4 + 3);
        if (black) rows[Math.floor(i / width)][i % width] = 1;
    }
    pen.putImageData(picture, 0, 0);
    return { canvas, width, height, rows };
}
