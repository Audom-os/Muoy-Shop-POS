/** What a promotion gives, in words. Used as its name until the shop writes another one. */
export const promoText = (p) => (p.percent_off != null && p.percent_off !== '' ? `បញ្ចុះ ${p.percent_off}%` : `ទិញ ${p.buy} ថែម ${p.free}`);

/**
 * "Buy X, get Y free" counts the pieces of one item, whatever its colours; the cheapest ones are free when prices differ.
 * App\Support\FreePieces counts the same way. Returns the free pieces by id, and by family how many more would be free now.
 */
export function freePieces(items) {
    const families = new Map();
    for (const item of items) {
        if (item.promo?.free) families.set(item.family, [...(families.get(item.family) ?? []), item]);
    }
    const free = new Map();
    const more = new Map();
    for (const [family, lines] of families) {
        const { buy, free: get } = lines[0].promo;
        const pieces = lines.reduce((n, i) => n + i.quantity, 0);
        const over = pieces % (buy + get);
        let left = Math.floor(pieces / (buy + get)) * get + Math.max(0, over - buy);
        if (over >= buy) more.set(family, buy + get - over);
        for (const item of lines.sort((a, b) => a.price - b.price || a.id - b.id)) {
            const n = Math.min(left, item.quantity);
            free.set(item.id, n);
            left -= n;
        }
    }
    return { free, more };
}
