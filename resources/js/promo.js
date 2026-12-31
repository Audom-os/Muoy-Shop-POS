export const PROMO = 'ទិញ 2 ថែម 1';

/**
 * Of an item on the promotion every third piece is free, whatever its colours; the cheapest ones when prices differ.
 * App\Support\BuyTwoGetOne counts the same way. Returns the free pieces by id, and the families one short of a free piece.
 */
export function freePieces(items) {
    const families = new Map();
    for (const item of items) {
        if (item.promo) families.set(item.family, [...(families.get(item.family) ?? []), item]);
    }
    const free = new Map();
    const almost = new Set();
    for (const [family, lines] of families) {
        const pieces = lines.reduce((n, i) => n + i.quantity, 0);
        let left = Math.floor(pieces / 3);
        if (pieces % 3 === 2) almost.add(family);
        for (const item of lines.sort((a, b) => a.price - b.price || a.id - b.id)) {
            const n = Math.min(left, item.quantity);
            free.set(item.id, n);
            left -= n;
        }
    }
    return { free, almost };
}
