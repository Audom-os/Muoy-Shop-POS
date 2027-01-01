/** Code 128, the barcode every scanner reads. Each number of the table is the widths of six bars and gaps. */
const WIDTHS = '212222 222122 222221 121223 121322 131222 122213 122312 132212 221213 221312 231212 112232 122132 122231 113222 123122 123221 223211 221132 221231 213212 223112 312131 311222 321122 321221 312212 322112 322211 212123 212321 232121 111323 131123 131321 112313 132113 132311 211313 231113 231311 112133 112331 132131 113123 113321 133121 313121 211331 231131 213113 213311 213131 311123 311321 331121 312113 312311 332111 314111 221411 431111 111224 111422 121124 121421 141122 141221 112214 112412 122114 122411 142112 142211 241211 221114 413111 241112 134111 111242 121142 121241 114212 124112 124211 411212 421112 421211 212141 214121 412121 111143 111341 131141 114113 114311 411113 411311 113141 114131 311141 411131 211412 211214 211232 2331112'.split(' ');
const [TO_C, TO_B, START_B, START_C, STOP] = [99, 100, 104, 105, 106];

/** The bars of a text as widths, black first. Null for letters such a barcode cannot hold, like Khmer. */
export function code128(text) {
    if (!/^[\x20-\x7e]+$/.test(text)) return null;
    const codes = [];
    let pairs = null; // writing digits two by two, which is half as wide
    for (let i = 0; i < text.length;) {
        const digits = /^\d*/.exec(text.slice(i))[0].length;
        const wanted = pairs ? digits >= 2 : digits >= (i && i + digits < text.length ? 6 : 4) && digits % 2 === 0;
        if (wanted !== pairs) {
            codes.push(wanted ? (pairs === null ? START_C : TO_C) : (pairs === null ? START_B : TO_B));
            pairs = wanted;
        }
        if (pairs) { codes.push(Number(text.slice(i, i + 2))); i += 2; } else codes.push(text.charCodeAt(i++) - 32);
    }
    const check = codes.reduce((sum, c, i) => sum + c * (i || 1), 0) % 103;
    return [...codes, check, STOP].flatMap((c) => [...WIDTHS[c]].map(Number));
}
